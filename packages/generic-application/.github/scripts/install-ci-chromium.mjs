import { spawnSync } from 'node:child_process';
import { pathToFileURL } from 'node:url';

// A real launch validates the runner's shared libraries as well as the browser
// binary. Do not re-install every optional font when the runtime already works.
export const launchProbe = `
const { chromium } = require('playwright');
(async () => {
  const browser = await chromium.launch({ headless: true });
  try {
    const page = await browser.newPage();
    await page.setContent('<title>CI Chromium readiness</title><main>Browser readiness</main>');
    if (await page.title() !== 'CI Chromium readiness') throw new Error('Browser readiness failed');
    if (!(await page.screenshot()).length) throw new Error('Browser rendering failed');
    console.log('Chromium readiness: launch and rendering passed');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error.message); process.exit(1); });
`;

function runCommand(command, args) {
  const result = spawnSync(command, args, { stdio: 'inherit' });
  if (result.error) console.error(result.error.message);
  return result.status ?? 1;
}

export function installChromium({ run = runCommand, platform = process.platform, node = process.execPath } = {}) {
  const install = ['--no-install', 'playwright', 'install', 'chromium'];
  if (run('npx', install) !== 0) throw new Error('Chromium binary installation failed');

  const probe = ['--input-type=commonjs', '-e', launchProbe];
  if (run(node, probe) === 0) return;

  // Hosted Linux images often already have the required runtime libraries.
  // If not, install the dependencies and require another successful launch.
  if (platform !== 'linux') throw new Error('Chromium readiness failed');
  if (run('npx', ['--no-install', 'playwright', 'install-deps', 'chromium']) !== 0) {
    throw new Error('Chromium system dependency installation failed');
  }
  if (run(node, probe) !== 0) throw new Error('Chromium readiness failed after installing dependencies');
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) installChromium();
