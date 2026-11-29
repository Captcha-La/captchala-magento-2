<?php
/**
 * CaptchaLa — Magento 2 / Adobe Commerce CAPTCHA module.
 *
 * @copyright Copyright (c) CaptchaLa <supply@captcha.la>
 * @license   https://opensource.org/licenses/OSL-3.0  Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace CaptchaLa\Captcha\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Source model for the "Widget mode" admin select. Values are the four
 * supported CaptchaLa widget products.
 */
final class Product implements OptionSourceInterface
{
    public const BIND  = 'bind';
    public const POPUP = 'popup';
    public const FLOAT = 'float';
    public const EMBED = 'embed';

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::BIND,  'label' => __('Bind to submit button (recommended)')],
            ['value' => self::POPUP, 'label' => __('Popup')],
            ['value' => self::FLOAT, 'label' => __('Floating widget')],
            ['value' => self::EMBED, 'label' => __('Embedded inline')],
        ];
    }
}
