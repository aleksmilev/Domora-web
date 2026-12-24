# Accessibility review (stage 12, pre-launch)

Date: 2026-12-24. Target: no axe "serious"/"critical" findings; Lighthouse Accessibility ≥ 95.

## What was checked, and how

| Check | Method | Result |
|---|---|---|
| Automated rules (WCAG 2.0/2.1 A and AA plus axe best practices) | axe-core 4.10.3 run in Firefox against the running site | Done for the pages below. |
| Keyboard: skip link, menu, filters, cart dialog, checkout focus | Real key presses and script checks in Firefox | Done. |
| Contrast of every text colour in `styles.css`, `orders.css`, `admin.css` | Computed WCAG ratios against white and the tinted backgrounds | Done; 3 groups fixed. |
| 200% zoom at 1280 px | Viewport of 640 px (same CSS width) | No horizontal scroll on `/`, `/category/mattresses`, a product page. |
| Reduced motion | Code review | One gap fixed (see Fixes). |

### Pages with no axe violations (after the fixes below)

`/`, `/categories`, `/category/mattresses`, `/category/mattresses?type=ty0`, `/search?q=несъществуващо`, a product page (`/product/galaxy-768`, also after a size change), `/stores`, `/privacy`, `/nope` (404), `/admin/portal`, `/order` steps 1, 2 (delivery and pickup) and 3, the cart dialog with lines, the mobile menu and the mobile filter panel (375 px).

### Keyboard behaviour confirmed

- First Tab stop is the skip link; it is visible on focus; Enter moves focus to `main`.
- Mobile menu: opens with the button, `aria-expanded` updates, Escape closes it and returns focus to the button.
- Cart dialog: opens with focus on "Затвори количката", Escape closes it, focus returns to the cart button.
- Product sizes: `aria-pressed` moves to the chosen size, focus stays on the button, and the price block sits in an `aria-live="polite"` `aria-atomic` region.
- Checkout: after "Продължи…" or "Обратно…" focus goes to the new step's heading (fixed, see below).
- By code review: admin dialogs focus their heading, confirm dialogs focus "Отказ" first, the product editor tabs handle Arrow/Home/End, checkout errors use `role="alert"` and focus the invalid field.

## Findings and fixes

| # | Severity | Finding | Fix |
|---|---|---|---|
| 1 | critical (axe `label`) | The hidden honeypot field on checkout step 2 had no label. | The wrapper is `aria-hidden="true"` (`checkout.js`); the field is already `tabindex="-1"`. |
| 2 | moderate | Checkout step changes replaced the content but left focus on a button that no longer existed. | `setStep()` moves focus to the new step's `h2` when the step changes (`checkout.js`, `orders.css`). |
| 3 | moderate | `checkout.js` forced `behavior: 'smooth'` when scrolling between steps; the CSS reduced-motion rule cannot override that. | Uses `'auto'` when `prefers-reduced-motion: reduce` matches. |
| 4 | serious (contrast) | Muted greys below 4.5:1 on tinted backgrounds: inactive checkout steps `#687687` on `#f5f7fa` (4.32:1); `--order-muted` `#697384` on the order reference box and the selected delivery option (4.4:1); the same kind of grey in `admin.css` on tinted rows (4.1–4.3:1). | All replaced with `#5b6677` (5.2:1 or better on every background used). |

Checked and fine: the sale red `#bd1531` is 6.3:1 on white (5.9:1 on `#f4f6f8`); body greys `#50575e`, `#555` are 7:1; footer greys on `#2a2a2a` are well above 4.5:1; the one remaining low value (`#767b80`) is a disabled label, which WCAG exempts.

## Not verified here (to check by hand before launch)

- **Lighthouse (mobile) scores.** Not run; target ≥ 95 on `/`, `/product/...`, `/order`.
- **Screen reader pass** (NVDA + Firefox or VoiceOver + Safari): one announcement per product card; `#catalog-count` updates; price block after a size change; checkout error announcements.
- **Logged-in admin pages**, which need credentials: `/admin/`, `/admin/manage?tab=products` with the product editor open, the orders tab with a dialog open. Run axe on each.
- **Real 200% browser zoom at 1280 px** on the checkout steps and the manage screen (only three storefront pages were measured at the equivalent width).
- The local database used for this review holds the production-style catalogue, not the demo one, so prices showed as 0,00 € and the demo product `pocket` does not exist locally. Re-run axe on `/product/pocket` against a demo-seeded database for a final look at discounted prices.

## Open serious issues

None known among the items checked above. The unchecked items are listed in the previous section.
