
import __runtimeData from "../../resources/runtime-data.cjs";
// Read-only service client. Never send this credential to official auction
// sources, media URLs, redirects, browsers, or the GitHub API.
export function privatePropertyReader({ token, fetchImpl = globalThis.fetch } = {}) {
  if (typeof token !== 'string' || !token.trim() || /[\r\n]/.test(token)) {
    throw new Error('Set the existing DEVI_API_TOKEN or API_WRITE_TOKEN privately before verification.');
  }

  return async (input) => {
    const url = new URL(input);
    if (url.origin !== __runtimeData.text("extension.javascript.JS_7cc83464d7573c80f717be81") || url.username || url.password
        || url.pathname !== '/api/v1/auctions' || url.hash
        || [...url.searchParams.keys()].some((key) => !['page', 'per_page'].includes(key))) {
      throw new Error('Private verifier may only read the canonical Property auction endpoint.');
    }
    let response;
    try {
      response = await fetchImpl(url.href, {
        method: 'GET', redirect: 'error', signal: AbortSignal.timeout(45_000),
        headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
      });
    } catch {
      // Do not echo fetch error/request objects which can include headers.
      throw new Error('Private Property read failed; no redirect or credential fallback attempted.');
    }
    if (!response.ok) throw new Error(`Private Property read returned HTTP ${response.status}.`);
    try {
      return await response.json();
    } catch {
      throw new Error('Private Property returned invalid JSON; response body withheld.');
    }
  };
}
