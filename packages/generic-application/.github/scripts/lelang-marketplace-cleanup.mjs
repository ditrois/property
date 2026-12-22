export const CLEANUP_TITLE = 'Hapus listing lelang Marketplace yang tanggal promosinya sudah lewat';

// Historical rows use `url`; newer operator entries use `marketplace_url`.
// Resolve both without rewriting the stored URL/checklist identity. A title or
// auction ID is insufficient because the same lot can have multiple offers.
export function marketplaceListingUrl(assignment) {
  const candidates = [assignment.url, assignment.marketplace_url]
    .filter((value) => value !== null && value !== undefined && value !== '');
  if (candidates.length === 0) return null;
  const parsed = candidates.map((value) => {
    if (typeof value !== 'string' || /\s/.test(value)) return null;
    try {
      const url = new URL(value);
      const match = /^\/marketplace\/item\/([1-9]\d*)\/?$/.exec(url.pathname);
      if (url.protocol !== 'https:' || !['www.facebook.com', 'web.facebook.com'].includes(url.hostname)
          || url.username || url.password || url.port || url.search || url.hash || !match) return null;
      return { id: match[1], url: value };
    } catch {
      return null;
    }
  });
  if (parsed.some((value) => value === null)) return null;
  if (new Set(parsed.map((value) => value.id)).size !== 1) {
    throw new Error(`Conflicting Marketplace URLs for auction ${assignment.auction_id}; cleanup blocked.`);
  }
  return parsed[0].url;
}

export function expiredMarketplaceAssignments(assignments, today) {
  return assignments.filter((assignment) =>
    assignment.status === 'published'
      // An explicit operator-recorded user decision is not a deletion result.
      // Keep publication/review history intact, but do not requeue that offer.
      && assignment.cleanup_disposition !== 'keep_out_of_stock'
      && /^\d{4}-\d{2}-\d{2}$/.test(String(assignment.published_deadline ?? ''))
      && assignment.published_deadline < today
      && marketplaceListingUrl(assignment) !== null
  );
}

export function cleanupIssueBody(assignments, account) {
  const rows = assignments.map((assignment, index) => {
    const url = marketplaceListingUrl(assignment);
    if (!url) throw new Error('Cleanup target has no unambiguous Facebook Marketplace URL.');
    return `### ${index + 1}. ${assignment.title}

- Auction ID: ${assignment.auction_id}
- Tanggal yang ditampilkan: **${assignment.published_deadline}**
- URL Marketplace: ${url}
- [ ] Verifikasi profil Facebook aktif adalah [${account.facebookName}](${account.facebookUrl}).
- [ ] Hapus listing melalui menu resmi Facebook Marketplace.
- [ ] Verifikasi URL tidak aktif dan listing tidak muncul di **Tawaran Anda**.
- [ ] Ubah ledger: \`status: "deleted"\`, isi \`deleted_at\` WITA dan \`deletion_verified_at\`.`;
  }).join('\n\n');

  return `Gunakan Chrome profile **${account.chromeProfile}** dan akun **${account.account}**.

Hapus hanya listing di bawah. Semuanya berasal dari ledger kanonis dan tanggal promosi yang ditampilkan sudah lewat. Jangan menghapus listing lain.

Penghapusan permanen memerlukan persetujuan pengguna saat tindakan. Bila pengguna memilih tetap stok habis/jangan hapus, jangan klik Delete dan jangan ubah status menjadi deleted. Catat keputusan hanya pada row offer yang tepat sebagai \`cleanup_disposition: "keep_out_of_stock"\`, beserta waktu dan sumber keputusan, agar offer tersebut tidak diminta dihapus lagi. Status stok/approval harus diverifikasi terpisah; keputusan ini bukan bukti approval atau deletion.

${rows}

## Selesai bila

- seluruh ${assignments.length} URL sudah tidak aktif;
- seluruh listing hilang dari **Tawaran Anda**;
- ledger sudah mencatat hasil per listing;
- rerun planner menghasilkan 0 target kadaluarsa.`;
}
