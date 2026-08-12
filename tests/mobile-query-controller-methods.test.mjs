import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const controllerPath = 'apps/platform/app/Http/Controllers/Api/V1/Mobile/MobileQueryController.php';
const source = readFileSync(controllerPath, 'utf8');

test('MobileQueryController does not redeclare PHP methods', () => {
  const methodNames = [...source.matchAll(/\b(?:public|protected|private)\s+function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/g)]
    .map((match) => match[1]);

  const duplicates = methodNames.filter((name, index) => methodNames.indexOf(name) !== index);

  assert.deepEqual([...new Set(duplicates)], []);
});

test('installations endpoint and scoped query helper use distinct method names', () => {
  assert.match(source, /public\s+function\s+installations\s*\(Request\s+\$request\)\s*:\s*JsonResponse/);
  assert.match(source, /private\s+function\s+installationQuery\s*\(array\s+\$scope\)\s*:\s*Builder/);
  assert.doesNotMatch(source, /private\s+function\s+installations\s*\(/);
  assert.match(source, /\$this->installationQuery\(\$scope\)/);
});
