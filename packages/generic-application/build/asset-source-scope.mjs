// Enumerate only approved generic source files. Never glob private runtime data.
import {createHash} from 'node:crypto';
import {lstatSync, readFileSync, realpathSync} from 'node:fs';
import {join, posix} from 'node:path';

export function assetCssSources(scope, root) {
    const legacy = scope?.publication_scope === 'generic_synthetic_slice_only'
        && scope.full_application === false && scope.publication_allowed === true;
    const full = scope?.schema === 2 && scope.publication_scope === 'full_application_code_with_private_operational_data'
        && scope.full_application === true && (scope.publication_allowed === true
            || (scope.publication_allowed === false && scope.candidate_only === true && scope.git_source_claimed === false));
    if ((!legacy && !full) || scope.private_runtime_publication_allowed !== false
        || scope.production_ready !== false || scope.generic_source_license !== 'MIT'
        || !Array.isArray(scope.files)) throw Error('Unreviewed asset source profile');
    if (realpathSync(root) !== root) throw Error('Direct source root required');
    const seen = new Set();const selected = [];
    for (const row of scope.files) {
        const name = row?.path;
        if (typeof name !== 'string' || !/^[A-Za-z0-9_./@+-]+$/.test(name)
            || posix.normalize(name) !== name || posix.isAbsolute(name)
            || name.split('/').some(part => part === '..' || part === '.git' || part.startsWith('.env'))
            || /^(?:runtime\/|\.github\/data\/|resources\/recurring-issues\/|app\/RuntimeConfig\/Generated\/)/.test(name)
            || seen.has(name) || typeof row.sha256 !== 'string' || !/^[a-f0-9]{64}$/.test(row.sha256)) throw Error('Unsafe or private asset source inventory');
        seen.add(name);
        if (!((name.startsWith('resources/views/') && name.endsWith('.blade.php'))
            || (name.startsWith('resources/js/') && name.endsWith('.js'))
            || (full && name.startsWith('app/') && name.endsWith('.php')))) continue;
        const filename = join(root, name);const info = lstatSync(filename);
        if (!info.isFile() || info.isSymbolicLink() || realpathSync(filename) !== filename || info.size > 2_000_000) throw Error('Untrusted asset source file');
        const raw = readFileSync(filename);
        if (raw.length !== info.size || createHash('sha256').update(raw).digest('hex') !== row.sha256) throw Error('Asset source changed');
        selected.push(posix.relative('resources/css', name));
    }
    if (!selected.length) throw Error('No approved asset sources');
    return selected.sort();
}
