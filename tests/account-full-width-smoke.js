const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '..');
const css = fs.readFileSync(path.join(root, 'assets/app.css'), 'utf8');
const version = fs.readFileSync(path.join(root, 'src/Core/Version.php'), 'utf8');
const layout = fs.readFileSync(path.join(root, 'views/layout.php'), 'utf8');
if (!version.includes("VERSION = '1.2.59'")) throw new Error('Account layout fix must bump the application version');
if (!css.includes('.account-grid{grid-template-columns:repeat(2,minmax(0,1fr))}')) throw new Error('Account cards must use equal-width columns');
if (!css.includes('.account-summary-panel .stack-form,.account-password-panel .stack-form{width:100%;max-width:none}')) throw new Error('Account forms must use the full card width');
if (css.includes('.account-password-panel .stack-form{max-width:620px}')) throw new Error('Password form must not retain a fixed max width');
for (const asset of ['app.css', 'theme.css', 'app.js', 'theme.js']) {
  if (!layout.includes(`assets/${asset}?v=1.2.59`)) throw new Error(`${asset} cache key must be bumped`);
}
console.log('Account full-width layout smoke: passed');
