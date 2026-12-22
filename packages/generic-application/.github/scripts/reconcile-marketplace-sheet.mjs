#!/usr/bin/env node
// Local authenticated connector/UI snapshots only. Never fetches Facebook or
// Google, never writes production, and never commits operational JSON.
import { readFile, writeFile } from 'node:fs/promises';
import { resolve } from 'node:path';
import { reconcileSheet } from './marketplace-sheet-reconciliation.mjs';

const [sheetPath, ledgerPath, sourcePaths, outputPrefix, mappingPath] = process.argv.slice(2);
if (!sheetPath || !ledgerPath || !sourcePaths || !outputPrefix || !mappingPath) throw new Error('Usage: sheet-snapshot.json ledger.json sources.json[,old-sources.json] output-prefix reviewed-mappings.json');
const read = async (path) => JSON.parse(await readFile(path, 'utf8'));
const snapshot = await read(sheetPath);
const ledger = await read(ledgerPath);
const sourceDocuments = await Promise.all(sourcePaths.split(',').map(read));
const config = await read(resolve('.github/data/fb-marketplace-accounts.json'));
const mappings = await read(mappingPath);
const output = reconcileSheet({ ledger, rows: snapshot.rows, accounts: config.accounts,
  sources: sourceDocuments.flatMap((document) => document.records), readAt: snapshot.read_at,
  spreadsheetId: snapshot.spreadsheet_id,
  reviewedMappings: Array.isArray(mappings) ? mappings : mappings.properties,
  reviewedNonProperty: Array.isArray(mappings) ? [] : mappings.non_property });
await writeFile(`${outputPrefix}-proposed-ledger.json`, JSON.stringify(output.ledger), { mode: 0o600 });
await writeFile(`${outputPrefix}-receipt.json`, JSON.stringify(output.receipt, null, 2), { mode: 0o600 });
console.log(JSON.stringify({ changed: output.changed, rows: output.receipt.sheet_rows,
  status: output.receipt.status, history_sha256: output.receipt.ledger_history_sha256,
  report: output.receipt.report }));
