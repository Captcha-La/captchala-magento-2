<?php
/**
 * CaptchaLa — Magento 2 / Adobe Commerce CAPTCHA module.
 *
 * @copyright Copyright (c) CaptchaLa <supply@captcha.la>
 * @license   https://opensource.org/licenses/OSL-3.0  Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace CaptchaLa\Captcha\Controller\Token;

use Captchala\Cms\Action;
use CaptchaLa\Captcha\Helper\CaptchalaClient;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;

/**
 * POST captchala/token — returns a fresh server token for the widget.
 *
 * Protected pages are served from the full-page cache, so the server token
 * cannot be part of the cached HTML; the widget asks for one here when the
 * page loads (and again if a token expires while the page is open).
 *
 * Response: {"code":0,"data":{"server_token":"..."}} or {"code":-1}.
 */
class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $jsonFactory,
        private readonly CaptchalaClient $client,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $result->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0', true);

        $action = (string)$this->request->getParam('action_name', '');
        if (!Action::isValid($action)) {
            return $result->setData(['code' => -1]);
        }
        $issue = $this->client->issueToken($action, (int)$this->storeManager->getStore()->getId());
        if ($issue === null || !$issue->isOk() || $issue->getToken() === null) {
            return $result->setData(['code' => -1]);
        }
        return $result->setData(['code' => 0, 'data' => ['server_token' => $issue->getToken()]]);
    }

    /**
     * The endpoint only hands out a short-lived token that anyone loading a
     * protected page receives anyway, so it does not need a form key (which
     * a cached page could not carry reliably).
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
