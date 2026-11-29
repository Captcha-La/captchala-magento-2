<?php
/**
 * CaptchaLa — Magento 2 / Adobe Commerce CAPTCHA module.
 *
 * @copyright Copyright (c) CaptchaLa <supply@captcha.la>
 * @license   https://opensource.org/licenses/OSL-3.0  Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace CaptchaLa\Captcha\Observer;

use Captchala\Cms\Action;
use CaptchaLa\Captcha\Helper\CaptchalaClient;
use CaptchaLa\Captcha\Helper\Config;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Action as ControllerAction;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Single shared observer for every protected POST event.
 *
 * Each event in etc/frontend/events.xml uses a virtual type of this class
 * (etc/frontend/di.xml) that sets per-form metadata in `$data`:
 *   - `action`        — Captchala\Cms\Action constant (login, register, ...)
 *   - `protect_field` — the system.xml flag controlling this form
 *
 * On token-validation failure the observer:
 *   1. Adds an error message via the message manager (CMS-native error
 *      stack — Magento renders it on the redirected page),
 *   2. Sets ACTION_FLAG_NO_DISPATCH so the controller skips its own
 *      handler,
 *   3. Redirects back to the referer.
 *
 */
class ValidateCaptcha implements ObserverInterface
{
    /** Hidden input emitted by Captchala\Cms\Widget. */
    public const TOKEN_FIELD = 'captchala_token';

    /** @var array<string, mixed> */
    private array $data;

    /**
     * @param array<string, mixed> $data Per-event arguments from events.xml.
     */
    public function __construct(
        private readonly Config $config,
        private readonly CaptchalaClient $client,
        private readonly CustomerSession $customerSession,
        private readonly ManagerInterface $messageManager,
        private readonly ActionFlag $actionFlag,
        private readonly RedirectInterface $redirect,
        private readonly StoreManagerInterface $storeManager,
        array $data = []
    ) {
        $this->data = $data;
    }

    public function execute(Observer $observer): void
    {
        $action       = (string)($this->data['action'] ?? '');
        $protectField = (string)($this->data['protect_field'] ?? '');

        if ($action === '' || !Action::isValid($action)) {
            return;
        }

        $storeId = (int)$this->storeManager->getStore()->getId();

        // Module disabled or not configured — no-op.
        if (!$this->config->isOperational($storeId)) {
            return;
        }
        // Per-form protection switch off.
        if ($protectField !== '' && !$this->config->isProtected($protectField, $storeId)) {
            return;
        }
        // Trusted-customer bypass.
        if ($this->config->skipLoggedIn($storeId) && $this->customerSession->isLoggedIn()) {
            return;
        }

        $controllerAction = $observer->getEvent()->getData('controller_action');
        if (!$controllerAction instanceof ControllerAction) {
            return;
        }

        $request = $controllerAction->getRequest();
        // Pre-dispatch only fires on POST handlers; double-check anyway.
        if (!$request->isPost()) {
            return;
        }

        $token = trim((string)$request->getParam(self::TOKEN_FIELD, ''));
        $sdk   = $this->client->getClient($storeId);
        if ($sdk === null) {
            return;
        }
        if ($token === '') {
            $this->fail($controllerAction, (string)__('Please complete the CAPTCHA verification.'));
            return;
        }

        // The visitor IP is not sent: behind a proxy or CDN the address seen
        // by the store can differ from the one the browser used.
        $result = $sdk->validate($token, false, null);
        if (!$result->isValid()) {
            $this->fail($controllerAction, $this->message($result->getError()));
            return;
        }

        // The token must have been issued for this form. (The public test
        // keys answer with the action "test".)
        $solvedFor = (string)$result->getAction();
        $isTestKey = str_starts_with($this->config->getAppKey($storeId), 'test_');
        if ($solvedFor !== '' && $solvedFor !== $action && !$isTestKey) {
            $this->fail($controllerAction, $this->message('action_mismatch'));
        }
    }

    /**
     * Translated, user-facing message for an API error code. Raw codes are
     * never shown to visitors.
     */
    private function message(?string $code): string
    {
        switch ((string)$code) {
            case 'token_expired':
                return (string)__('The CAPTCHA verification expired. Please verify again.');
            case 'token_consumed':
                return (string)__('This CAPTCHA verification was already used. Please verify again.');
            case 'action_mismatch':
            case 'hostname_mismatch':
                return (string)__('The CAPTCHA verification does not match this form. Please verify again.');
            case 'request_failed':
                return (string)__('The CAPTCHA service could not be reached. Please try again shortly.');
            case 'rate_limit_exceeded':
                return (string)__('Too many CAPTCHA attempts. Please wait a moment and try again.');
            case 'invalid_app_key':
            case 'invalid_app_secret':
            case 'app_not_found':
            case 'app_disabled':
                return (string)__('CAPTCHA is not configured correctly on this store. Please contact the store owner.');
            default:
                return (string)__('CAPTCHA verification failed. Please try again.');
        }
    }

    /**
     * Push a CMS-native error onto the form, halt dispatch, redirect back
     * to the form. Mirrors the canonical Magento "predispatch fails →
     * redirect to referer" pattern used by the core captcha module.
     */
    private function fail(ControllerAction $controllerAction, string $message): void
    {
        $this->messageManager->addErrorMessage($message);
        $this->actionFlag->set('', ControllerAction::FLAG_NO_DISPATCH, true);

        $response = $controllerAction->getResponse();
        if (method_exists($response, 'setRedirect')) {
            $response->setRedirect($this->redirect->getRefererUrl());
        }
    }
}
