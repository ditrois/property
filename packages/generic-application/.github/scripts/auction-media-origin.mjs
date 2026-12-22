
import __runtimeData from "../../resources/runtime-data.cjs";
// Non-secret public origin read back from the current production R2 mirror
// configuration on 9 December 2026. A hostname change needs explicit review;
// never accept arbitrary r2.dev/S3 tenants or the official upstream hotlinks.
export const AUCTION_MEDIA_BASE = __runtimeData.text("extension.javascript.JS_288361299277f65ebebb3d42");

export function isMirroredAuctionPhoto(value) {
  if (typeof value !== 'string') return false;
  try {
    const url = new URL(value);
    const base = new URL(AUCTION_MEDIA_BASE);
    return url.origin === base.origin && !url.username && !url.password
      && !url.search && !url.hash && url.pathname.startsWith(base.pathname)
      && url.pathname.length > base.pathname.length
      && !/%(?:2f|5c|00)/i.test(url.pathname);
  } catch {
    return false;
  }
}
