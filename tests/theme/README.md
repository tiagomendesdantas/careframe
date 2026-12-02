# Theme checks

Two scripts and a fixture. None of it ships.

| File | What it does |
|---|---|
| `contrast.mjs` | Computes WCAG contrast for every text and background pair of the three designs in `theme/careframe-theme/inc/designs.json`. Exits 1 under 4.5:1 (3:1 for the focus ring) and prints the nearest passing colour. |
| `shots.cjs` | Opens the theme in Chromium: screenshots of each design at 1440, 390 and 320 px, plus checks a screenshot cannot show (requests to other hosts, horizontal overflow, 44 px header targets, menu keyboard behaviour, fonts loaded, an axe scan when `axe-core` is installed). |
| `mu-plugins/` | Fixture mounted into WordPress. `?cf_design=<slug>` makes a request behave as if that preset were applied; `?cf_seed=1` creates the test content. |

```sh
node tests/theme/contrast.mjs

# Theme alone
npx wp-playground-cli server --port=9410 \
  --mount="$PWD/theme/careframe-theme:/wordpress/wp-content/themes/careframe-theme" \
  --mount="$PWD/tests/theme/mu-plugins:/wordpress/wp-content/mu-plugins" \
  --blueprint="$PWD/tests/theme/blueprint.json"

# Theme with Elementor (unzip Elementor into dev/vendor/elementor-src first)
npx wp-playground-cli server --port=9410 \
  --mount="$PWD/theme/careframe-theme:/wordpress/wp-content/themes/careframe-theme" \
  --mount="$PWD/tests/theme/mu-plugins:/wordpress/wp-content/mu-plugins" \
  --mount="$PWD/dev/vendor/elementor-src/elementor:/wordpress/wp-content/plugins/elementor" \
  --blueprint="$PWD/tests/theme/blueprint-elementor.json"

# In another terminal (needs the `playwright` package; NODE_PATH may point at one installed elsewhere)
node tests/theme/shots.cjs
CF_THEME_SCREENSHOT=1 node tests/theme/shots.cjs   # also rewrites the theme's screenshot.png
```

Screenshots land in `docs/screenshots/theme/`.
