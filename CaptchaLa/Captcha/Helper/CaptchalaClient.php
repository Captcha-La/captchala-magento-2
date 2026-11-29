<?php
/**
 * CaptchaLa — Magento 2 / Adobe Commerce CAPTCHA module.
 *
 * @copyright Copyright (c) CaptchaLa <supply@captcha.la>
 * @license   https://opensource.org/licenses/OSL-3.0  Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace CaptchaLa\Captcha\Helper;

use Captchala\Client;
use Captchala\IssueResult;

/**
 * Builds the SDK client from store configuration and wraps server-token
 * issuance.
 */
class CaptchalaClient
{
    /** Server-token lifetime in seconds (API maximum). */
    public const TOKEN_TTL = 900;

    /** @var array<int, Client> */
    private array $clients = [];

    public function __construct(
        private readonly Config $config
    ) {
    }

    /**
     * SDK client for the store, or null when the module is not configured.
     */
    public function getClient(?int $storeId = null): ?Client
    {
        $key = (int)$storeId;
        if (isset($this->clients[$key])) {
            return $this->clients[$key];
        }
        if (!$this->config->isOperational($storeId)) {
            return null;
        }
        return $this->clients[$key] = new Client(
            $this->config->getAppKey($storeId),
            $this->config->getAppSecret($storeId)
        );
    }

    /**
     * Issue a server token for an action. The token is not bound to the
     * visitor IP: behind a proxy or private relay the address seen by the
     * store can differ from the one the browser uses.
     */
    public function issueToken(string $action, ?int $storeId = null): ?IssueResult
    {
        $client = $this->getClient($storeId);
        if ($client === null) {
            return null;
        }
        return $client->issueServerToken($action, null, self::TOKEN_TTL, null, null);
    }
}
