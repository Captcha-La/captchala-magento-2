# CaptchaLa for Magento 2 / Adobe Commerce

This module adds the CaptchaLa CAPTCHA to the storefront's customer login,
registration, forgot-password, contact-us, product review and "send to a
friend" forms, without code changes.

- **Compatible:** Magento Open Source / Adobe Commerce 2.4.x.
- **PHP:** 8.1+
- **License:** OSL-3.0

## Install

### From Composer (recommended)

```bash
composer require captchala/module-captcha
bin/magento module:enable CaptchaLa_Captcha
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

### From the ZIP (app/code)

1. Unzip into `app/code/CaptchaLa/Captcha/`.
2. Install the CaptchaLa PHP SDK: `composer require captchala/captchala-php:^1.2.8`.
3. Run the `bin/magento` commands above (from `module:enable` on).

## Configure

In the admin: **Stores → Configuration → Customers → CaptchaLa**.

| Field | What to put |
|---|---|
| **Enable** | Yes |
| **App Key** | From <https://dash.captcha.la/> |
| **App Secret** | From <https://dash.captcha.la/> (encrypted at rest) |
| **Widget mode** | `bind` (recommended), `popup`, `float`, or `embed` |
| **Language** | BCP-47 tag (e.g. `ja`, `pt-BR`) or `auto` |
| **Protect …** (six toggles) | One per protected form |
| **Skip CAPTCHA for logged-in customers** | Yes (recommended) |

Save → flush cache. The widget appears on every form whose protection
toggle is on.

## What gets protected

- Customer **login**
- Customer **registration**
- Customer **forgot-password**
- **Contact-us** form
- Product **review** form
- **"Send to friend"** form

Not covered yet: checkout, and the login pop-up used inside checkout.

## How it works

1. The protected form contains the CaptchaLa widget. Because pages can be
   served from the full-page cache, the widget asks the store
   (`POST /captchala/token`) for a short-lived server token when the page
   loads, then starts. The loader comes from `cdn.captcha-cdn.net`.
2. The visitor completes the check; the widget writes a one-time pass token
   into the hidden `captchala_token` field.
3. When the form is posted, an observer on the controller's pre-dispatch
   event validates the pass token on your server and checks it was issued
   for the same form. On failure the request is stopped, an error message is
   shown and the visitor is sent back to the form.

CSP: `*.captcha.la`, `*.captchala.com` and `*.captcha-cdn.net` are allowed in
`etc/csp_whitelist.xml`. Inline scripts are rendered through Magento's
`SecureHtmlRenderer`, so they carry the CSP nonce where one is used.

## Privacy

The visitor's browser loads the widget from CaptchaLa and talks to
CaptchaLa to complete the check; the store sends the pass token to
CaptchaLa for verification. See <https://captcha.la/privacy>.

## Support

- **Email:** supply@captcha.la
- **Marketplace listing:** _(pending first review)_

## License

OSL-3.0 — see `LICENSE.txt` (forced by Marketplace policy).
