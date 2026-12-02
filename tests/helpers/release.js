'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const versionSource = fs.readFileSync(path.join(root, 'src/Core/Version.php'), 'utf8');
const versionMatch = versionSource.match(/public\s+const\s+VERSION\s*=\s*['"](\d+\.\d+\.\d+)['"]/);
const schemaMatch = versionSource.match(/public\s+const\s+SCHEMA_TARGET\s*=\s*(\d+)\s*;/);
assert.ok(versionMatch, 'Version::VERSION must use semantic versioning');
assert.ok(schemaMatch, 'Version::SCHEMA_TARGET must be an integer');
const version = versionMatch[1];
const schemaTarget = Number(schemaMatch[1]);
const migrationsDirectory = path.join(root, 'database/migrations');
const migrationNumbers = fs.readdirSync(migrationsDirectory).map((name) => name.match(/^(\d{3})_[a-z0-9_-]+\.php$/i)).filter(Boolean).map((match) => Number(match[1])).sort((a, b) => a - b);
assert.ok(migrationNumbers.length > 0, 'at least one numbered migration must exist');
assert.deepEqual(migrationNumbers, Array.from({ length: migrationNumbers.length }, (_, index) => index + 1), 'migration numbers must remain contiguous');
assert.equal(schemaTarget, migrationNumbers[migrationNumbers.length - 1], 'schema target must match the latest numbered migration');
function assetCacheKey(asset) { return 'assets/' + asset + '?v=' + version; }
const entrypointAssets = { 'views/layout.php': ['theme.js', 'app.css', 'theme.css', 'app.js'], 'login.php': ['theme.js', 'app.css', 'theme.css', 'app.js'], 'install.php': ['app.css', 'theme.css', 'install.css', 'theme.js'] };
for (const [file, assets] of Object.entries(entrypointAssets)) { const source = fs.readFileSync(path.join(root, file), 'utf8'); for (const asset of assets) assert.ok(source.includes(assetCacheKey(asset)), file + ' must use the current cache key for ' + asset); }
function hasAssetCacheKey(source, asset) { return source.includes(assetCacheKey(asset)); }
function assertAssetCacheKeys(source, assets) { for (const asset of assets) assert.ok(hasAssetCacheKey(source, asset), asset + ' cache key must match the current application version'); }
function assertReleaseMetadata() { assert.match(version, /^\d+\.\d+\.\d+$/); assert.ok(Number.isInteger(schemaTarget) && schemaTarget > 0); return { version, schemaTarget }; }
module.exports = { root, version, schemaTarget, assetCacheKey, hasAssetCacheKey, assertAssetCacheKeys, assertReleaseMetadata };
