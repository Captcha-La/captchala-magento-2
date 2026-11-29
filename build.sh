#!/usr/bin/env bash
# CaptchaLa Magento 2 module package.
#
# Output: plugins/magento2/release/magento2-<version>.zip
#
# Adobe Commerce Marketplace format: the module's composer.json sits at the
# root of the zip, and dependencies (captchala/captchala-php from Packagist)
# are resolved by Composer at install time, so no vendor/ is bundled.
#
# The build resolves the SDK the package asks for (Packagist, or
# CAPTCHALA_SDK_PATH = a local checkout used as a composer path repository
# for pre-release checks) and refuses to package when that SDK is older
# than 1.2.8.
#
#   ./build.sh
#   CAPTCHALA_SDK_PATH=/path/to/captchala-php ./build.sh
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
VERSION="${VERSION:-$(cat "$HERE/VERSION" 2>/dev/null || cat "$HERE/../VERSION")}"
SRC="$HERE/CaptchaLa/Captcha"
OUT_DIR="$HERE/release"

grep -q "\"version\": \"${VERSION}\"" "$SRC/composer.json" \
    || { echo "composer.json version does not match plugins/VERSION (${VERSION})" >&2; exit 2; }

grep -q '"captchala/captchala-php": "^1.2.8"' "$SRC/composer.json" \
    || { echo "composer.json must require captchala/captchala-php ^1.2.8" >&2; exit 2; }

SDK_CHECK="$(mktemp -d)"
trap 'rm -rf "$SDK_CHECK"' EXIT
(
    cd "$SDK_CHECK"
    echo '{"require":{}}' > composer.json
    if [[ -n "${CAPTCHALA_SDK_PATH:-}" ]]; then
        composer config repositories.captchala-sdk \
            "{\"type\":\"path\",\"url\":\"${CAPTCHALA_SDK_PATH}\",\"options\":{\"symlink\":false,\"versions\":{\"captchala/captchala-php\":\"1.2.9\"}}}"
    fi
    composer require --no-interaction --no-progress --quiet 'captchala/captchala-php:^1.2.8'
)
# Require captchala/captchala-php 1.2.8 or newer in the bundled vendor/.
SDK_VERSION="$(php -r '$i = require $argv[1]; echo ltrim($i["versions"]["captchala/captchala-php"]["pretty_version"] ?? "", "v");' "$SDK_CHECK/vendor/composer/installed.php")"
if ! php -r 'exit(version_compare($argv[1], "1.2.8", ">=") ? 0 : 1);' "$SDK_VERSION"; then
    echo "bundled captchala-php (${SDK_VERSION:-unknown}) is older than 1.2.8; aborting" >&2
    exit 1
fi

rm -rf "$OUT_DIR"
mkdir -p "$OUT_DIR"
( cd "$SRC" && zip -qr "$OUT_DIR/magento2-${VERSION}.zip" . -x '.*' -x 'vendor/*' -x 'composer.lock' )
echo "==> wrote $OUT_DIR/magento2-${VERSION}.zip"
ls -lh "$OUT_DIR/magento2-${VERSION}.zip"
