<?php
/**
 * CaptchaLa — Magento 2 / Adobe Commerce CAPTCHA module.
 *
 * @copyright Copyright (c) CaptchaLa <supply@captcha.la>
 * @license   https://opensource.org/licenses/OSL-3.0  Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace CaptchaLa\Captcha\Helper;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Typed accessor for every CaptchaLa system.xml field. All reads go through
 * Magento's ScopeConfigInterface so the values respect website / store-view
 * overrides. App secret is decrypted via EncryptorInterface (matches the
 * obscure backend_model declared in system.xml).
 */
final class Config
{
    public const XML_PATH_PREFIX = 'captchala/captchala_settings/';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->flag('enabled', $storeId);
    }

    public function getAppKey(?int $storeId = null): string
    {
        return trim((string)$this->value('app_key', $storeId));
    }

    public function getAppSecret(?int $storeId = null): string
    {
        $raw = (string)$this->value('app_secret', $storeId);
        if ($raw === '') {
            return '';
        }
        // Magento returns the encrypted blob; decrypt for outbound API calls.
        return (string)$this->encryptor->decrypt($raw);
    }

    public function getProduct(?int $storeId = null): string
    {
        $v = trim((string)$this->value('product', $storeId));
        return $v !== '' ? $v : 'bind';
    }

    public function getLang(?int $storeId = null): string
    {
        $v = trim((string)$this->value('lang', $storeId));
        return $v !== '' ? $v : 'auto';
    }

    public function isProtected(string $field, ?int $storeId = null): bool
    {
        return $this->flag($field, $storeId);
    }

    public function skipLoggedIn(?int $storeId = null): bool
    {
        return $this->flag('skip_logged_in', $storeId);
    }

    /**
     * Return true when the module is wired up enough to actually run
     * (master switch + non-empty key/secret). Cheap pre-check for observers
     * and blocks.
     */
    public function isOperational(?int $storeId = null): bool
    {
        return $this->isEnabled($storeId)
            && $this->getAppKey($storeId) !== ''
            && $this->getAppSecret($storeId) !== '';
    }

    private function value(string $field, ?int $storeId): mixed
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_PREFIX . $field,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    private function flag(string $field, ?int $storeId): bool
    {
        return (bool)$this->scopeConfig->isSetFlag(
            self::XML_PATH_PREFIX . $field,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }
}
