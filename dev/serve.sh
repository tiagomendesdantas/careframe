#!/bin/bash
# Local demo: WordPress + Elementor + Careframe plugin and theme, with one preset applied.
# Usage: dev/serve.sh [clinic|human-services|local-services] [port]
set -euo pipefail
cd "$(dirname "$0")/.."
PRESET="${1:-clinic}"
PORT="${2:-9420}"
mkdir -p dev/.playground
echo "$PRESET" > dev/.playground/cf-preset.txt
if [ ! -d dev/vendor/elementor-src/elementor ]; then
	mkdir -p dev/vendor
	curl -sL -o dev/vendor/elementor.zip "https://downloads.wordpress.org/plugin/elementor.4.4.2.zip"
	mkdir -p dev/vendor/elementor-src && unzip -q dev/vendor/elementor.zip -d dev/vendor/elementor-src
fi
exec npx wp-playground-cli server --port="$PORT" --php=8.3 \
	--mount="$PWD/plugin/careframe:/wordpress/wp-content/plugins/careframe" \
	--mount="$PWD/theme/careframe-theme:/wordpress/wp-content/themes/careframe-theme" \
	--mount="$PWD/dev/vendor/elementor-src/elementor:/wordpress/wp-content/plugins/elementor" \
	--mount="$PWD/dev/.playground/cf-preset.txt:/wordpress/wp-content/cf-preset.txt" \
	--mount="$PWD/dev/mu-plugins:/wordpress/wp-content/mu-plugins" \
	--blueprint="$PWD/dev/blueprints/demo.json" --login
