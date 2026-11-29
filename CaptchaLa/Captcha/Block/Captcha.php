<?php
/**
 * CaptchaLa — Magento 2 / Adobe Commerce CAPTCHA module.
 *
 * @copyright Copyright (c) CaptchaLa <supply@captcha.la>
 * @license   https://opensource.org/licenses/OSL-3.0  Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace CaptchaLa\Captcha\Block;

use Captchala\Cms\Action;
use Captchala\Cms\Widget;
use CaptchaLa\Captcha\Helper\Config;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/**
 * The block that layout XML inserts into each protected form. The
 * `action` and `protect_field` arguments are set per form in layout XML.
 *
 * Protected pages may be served from the full-page cache, so the block
 * never embeds a server token: the page asks captchala/token for one when
 * it loads and then starts the widget (see the template).
 */
class Captcha extends Template
{
    public function __construct(
        Context $context,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getAction(): string
    {
        $a = (string)$this->getData('action');
        return $a !== '' ? $a : Action::GENERIC_FORM;
    }

    public function getProtectField(): string
    {
        return (string)$this->getData('protect_field');
    }

    /**
     * Widget pieces, or null when CaptchaLa is off for this form.
     *
     * @return array{markup:string,loader_url:string,inline_script:string,element_id:string,token_url:string,action:string}|null
     */
    public function getWidgetParts(): ?array
    {
        $storeId = (int)$this->_storeManager->getStore()->getId();
        if (!$this->config->isOperational($storeId)) {
            return null;
        }
        $protect = $this->getProtectField();
        if ($protect !== '' && !$this->config->isProtected($protect, $storeId)) {
            return null;
        }
        $action = $this->getAction();
        if (!Action::isValid($action)) {
            return null;
        }

        $product = $this->config->getProduct($storeId);
        $tokenUrl = $this->getUrl('captchala/token', ['_secure' => $this->getRequest()->isSecure()]);
        $parts = Widget::renderParts(
            $this->config->getAppKey($storeId),
            '',
            $action,
            [
                'product'        => $product,
                'lang'           => $this->config->getLang($storeId),
                // The widget asks this endpoint for a new server token if
                // the current one expires while the page is open.
                'refresh_url'    => $tokenUrl,
                'refresh_action' => 'captchala_token',
                'refresh_scene'  => $action,
            ]
        );
        if ($product === 'bind') {
            // In bind mode the challenge opens from the submit button and
            // nothing is mounted in the div, so drop the attribute that makes
            // the loader draw a placeholder bar there.
            $parts['markup'] = str_replace(' data-captchala ', ' ', $parts['markup']);
        }
        $parts['token_url'] = $tokenUrl;
        $parts['action'] = $action;
        return $parts;
    }

    /**
     * Inline script: registers the widget boot function and starts it once a
     * server token has been fetched.
     */
    public function getStartScript(array $parts): string
    {
        $id = json_encode($parts['element_id']);
        return 'window.__captchalaBoot=window.__captchalaBoot||{};'
            . 'window.__captchalaBoot[' . $id . ']=function(){' . $parts['inline_script'] . '};'
            . '(function(){'
            . 'var id=' . $id . ',url=' . json_encode($parts['token_url'], JSON_UNESCAPED_SLASHES)
            . ',scene=' . json_encode($parts['action']) . ';'
            . 'function go(){var el=document.getElementById(id);if(!el){return;}'
            . 'var fd=new FormData();fd.append("action","captchala_token");fd.append("action_name",scene);'
            . 'fetch(url,{method:"POST",credentials:"same-origin",body:fd})'
            . '.then(function(r){return r.json();})'
            . '.then(function(j){var t=(j&&j.data)?j.data.server_token:"";'
            . 'if(!t){console.error("[captchala] server token unavailable");return;}'
            . 'el.setAttribute("data-server-token",t);window.__captchalaBoot[id]();})'
            . '.catch(function(e){console.error("[captchala] server token request failed",e);});}'
            // In bind mode the widget submits the form programmatically after
            // a successful check. That skips the form's submit event, so
            // Magento's own handler never adds the form key (contact and
            // forgot-password forms rely on it), and it leaves out the clicked
            // submit button. Add both as hidden fields first.
            . 'function addHidden(form,name,value,mark){var h=document.createElement("input");h.type="hidden";h.name=name;h.value=value;'
            . 'if(mark){h.setAttribute(mark,"1");}form.appendChild(h);}'
            . 'function keep(){var el=document.getElementById(id);if(!el||!el.closest){return;}'
            . 'el.addEventListener("captchala:success",function(){'
            . 'if((el.getAttribute("data-product")||"bind")!=="bind"){return;}'
            . 'var form=el.closest("form");if(!form){return;}'
            . 'if(!form.querySelector("input[name=form_key]")){'
            . 'var fk=document.querySelector("input[name=form_key]");'
            . 'var m=document.cookie.match(/(?:^|; )form_key=([^;]*)/);'
            . 'var v=fk?fk.value:(m?decodeURIComponent(m[1]):"");'
            . 'if(v){addHidden(form,"form_key",v,"");}}'
            . 'if(form.querySelector("input[data-captchala-submitter]")){return;}'
            . 'var sel=el.getAttribute("data-bind-to");'
            . 'var btn=sel?document.querySelector(sel):(form.querySelector("button[type=submit]")||form.querySelector("input[type=submit]")||form.querySelector("button:not([type])"));'
            . 'if(!btn||!btn.name){return;}'
            . 'addHidden(form,btn.name,btn.value||"","data-captchala-submitter");});}'
            . 'function start(){keep();go();}'
            . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",start);}else{start();}'
            . '})();';
    }
}
