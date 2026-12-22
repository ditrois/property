import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
import {mkdtempSync, mkdirSync, writeFileSync, rmSync, symlinkSync, realpathSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join, dirname} from 'node:path';
import test from 'node:test';
import {assetCssSources} from './asset-source-scope.mjs';

test('strict asset inventory preserves the slice and separately admits full generic code', () => {
    const root = realpathSync(mkdtempSync(join(tmpdir(), 'property-assets-synthetic-')));
    try {
        const files = {'resources/views/example.blade.php': '<p class="flex">Synthetic</p>',
            'resources/js/example.js': '// synthetic', 'app/Example.php': '<?php // generic synthetic UI'};
        for (const [name, raw] of Object.entries(files)) {mkdirSync(dirname(join(root, name)), {recursive: true});writeFileSync(join(root, name), raw);}
        const rows = Object.entries(files).map(([path, raw]) => ({path, sha256: createHash('sha256').update(raw).digest('hex')}));
        const common = {files: rows, publication_allowed: true, private_runtime_publication_allowed: false,
            production_ready: false, generic_source_license: 'MIT'};
        const legacy = {...common, publication_scope: 'generic_synthetic_slice_only', full_application: false};
        assert.deepEqual(assetCssSources(legacy, root), ['../js/example.js', '../views/example.blade.php']);
        const full = {...common, schema: 2, publication_scope: 'full_application_code_with_private_operational_data', full_application: true};
        assert.deepEqual(assetCssSources(full, root), ['../../app/Example.php', '../js/example.js', '../views/example.blade.php']);
        assert.deepEqual(assetCssSources({...full, publication_allowed: false, candidate_only: true, git_source_claimed: false}, root), assetCssSources(full, root));
        for (const change of [{full_application: false}, {schema: 1}, {publication_scope: 'unknown'}, {publication_allowed: false},
            {private_runtime_publication_allowed: true}, {production_ready: true}, {generic_source_license: 'unknown'}]) {
            assert.throws(() => assetCssSources({...full, ...change}, root));
        }
        for (const path of ['../escape', '.env', 'runtime/config/operator.json', '.github/data/ledger.json',
            'resources/recurring-issues/private.md', 'app/RuntimeConfig/Generated/C_aaaaaaaaaaaaaaaaaaaaaaaa.php']) {
            assert.throws(() => assetCssSources({...full, files: [...rows, {path, sha256: 'a'.repeat(64)}]}, root));
        }
        assert.throws(() => assetCssSources({...full, files: [...rows, rows[0]]}, root));
        writeFileSync(join(root, 'app/Example.php'), '<?php // changed');assert.throws(() => assetCssSources(full, root));
        rmSync(join(root, 'app/Example.php'));symlinkSync(join(root, 'resources/js/example.js'), join(root, 'app/Example.php'));
        assert.throws(() => assetCssSources(full, root));
    } finally {rmSync(root, {recursive: true});}
});
