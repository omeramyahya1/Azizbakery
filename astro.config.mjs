// @ts-check
import { defineConfig } from 'astro/config';
import { readFileSync, writeFileSync, copyFileSync, existsSync, unlinkSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

/**
 * Turns the static build into the PHP-hosted site:
 *  - dist/index.html → dist/index.php, with the baked-in menu JSON replaced by a PHP
 *    call that reads the live menu on every request (so client edits show instantly).
 *  - copies the seed menu to dist/private/menu.default.json.
 */
function phpMenu() {
  return {
    name: 'aziz-php-menu',
    hooks: {
      'astro:build:done': ({ dir, logger }) => {
        const out = fileURLToPath(dir);
        const passwordFile = `${out}private/initial-password.php`;
        if (!existsSync(passwordFile)) {
          throw new Error('Missing initial admin password. Run `npm run set-password` first, then build again.');
        }

        const html = readFileSync(`${out}index.html`, 'utf8');
        const pattern = /(<script[^>]*id="menu-data"[^>]*>)[\s\S]*?(<\/script>)/;
        if (!pattern.test(html)) throw new Error('menu-data script not found in index.html');
        const php =
          "<?php require __DIR__ . '/private/lib.php'; $menuJson = menu_json_for_html(); ?>" +
          html.replace(pattern, '$1<?php echo $menuJson; ?>$2');
        writeFileSync(`${out}index.php`, php);
        unlinkSync(`${out}index.html`);

        copyFileSync(new URL('./src/data/menu.default.json', import.meta.url), `${out}private/menu.default.json`);
        logger.info('index.php + private/menu.default.json written');
      },
    },
  };
}

export default defineConfig({
  build: {
    inlineStylesheets: 'always',
  },
  devToolbar: { enabled: false },
  integrations: [phpMenu()],
});
