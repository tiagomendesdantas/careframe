#!/bin/bash
# Builds the files a buyer downloads: dist/careframe.zip, dist/careframe-theme.zip and
# dist/careframe-kit-<version>.zip (both plus the docs).
set -euo pipefail
cd "$(dirname "$0")/.."
VERSION=$(grep -m1 "Version:" plugin/careframe/careframe.php | awk '{print $NF}')
rm -rf dist && mkdir -p dist/stage
( cd plugin && zip -qr ../dist/careframe.zip careframe -x '*.DS_Store' )
( cd theme && zip -qr ../dist/careframe-theme.zip careframe-theme -x '*.DS_Store' )
cp dist/careframe.zip dist/careframe-theme.zip dist/stage/
cp docs/getting-started.md docs/crm.md dist/stage/
cp LICENSE dist/stage/LICENSE.txt 2>/dev/null || true
( cd dist/stage && zip -qr "../careframe-kit-$VERSION.zip" . )
rm -rf dist/stage
ls -la dist
# Nothing from dev/, tests/ or campaign/ may ship.
if unzip -l dist/careframe.zip | grep -qE "tests/|dev/|node_modules|\.git/"; then echo "unexpected files in plugin zip"; exit 1; fi
