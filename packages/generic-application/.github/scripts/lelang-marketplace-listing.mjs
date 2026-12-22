
import __runtimeData from "../../resources/runtime-data.cjs";
/**
 * Marketplace field values for an auction lot.
 *
 * Separate from the planner because the planner runs on import (top-level await),
 * so anything worth testing has to live outside it.
 */

/** The value Facebook's Marketplace price field will actually accept. */
export const MAX_MARKETPLACE_PRICE = __runtimeData.value("extension.javascript.JS_bb421fa35db885ce507b0ef5");

export function formatLongRupiah(value) {
  return `Rp${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value ?? 0))}`;
}

/**
 * Facebook's Marketplace price field rejects values above ~one billion, and a
 * lot's limit price is very often above it — 119 of the 171 live lots are. The
 * property planner solves this the same way: enter the figure in thousands and
 * keep the true price in the caption, which is the text a buyer actually reads.
 */
export function marketplaceFieldPrice(lot) {
  const amount = Number(lot?.harga_limit ?? 0);
  if (!Number.isFinite(amount) || amount <= 0) return 0;
  return amount <= MAX_MARKETPLACE_PRICE ? amount : Math.trunc(amount / 1_000);
}

/** Whether the operator has to be told the field value is not the real price. */
export function isScaledPrice(lot) {
  return marketplaceFieldPrice(lot) !== Number(lot?.harga_limit ?? 0);
}
