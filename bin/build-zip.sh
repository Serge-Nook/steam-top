#!/usr/bin/env bash
# Builds an installable WordPress plugin archive: build/steam-top-<version>.zip
set -euo pipefail
cd "$(dirname "$0")/.."
version=$(sed -n 's/^ \* Version: *//p' steam-top.php | head -1)
rm -rf build && mkdir -p build/steam-top
cp -r steam-top.php uninstall.php readme.txt includes assets languages build/steam-top/
(cd build && zip -qr "steam-top-${version}.zip" steam-top)
echo "build/steam-top-${version}.zip"
