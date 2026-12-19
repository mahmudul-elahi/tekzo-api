# Coming soon products: expected price and booking money

Staff can now mark a product as **Coming Soon** in the POS and give it an expected price and, optionally, booking money for pre-booking. The website should show these, in the style of "৳25,000 (Expected)" used by phone price sites.

The POS and `tekzo-api` changes are done. This guide lists what to change in `tekzo_website`. Until it ships, a coming soon product looks like any other product: its expected price shows as a normal price, and the button says "Stock Out" (or "Pre-Order" when pre-booking is on).

## What staff do in the POS

**Products → ⋮ → Mark as Coming Soon** opens a popup with:

| Field | Saved as | Notes |
| --- | --- | --- |
| Expected price, per variant | the variant's price (MRP, no discount) | Required, above 0 |
| Allow pre-booking | `is_prebook` on every variant | |
| Booking money | `products.booking_amount` (existing) | Required when pre-booking is on |

Marking a product as coming soon also turns **Stock off** on all its variants, so it can't be bought outright. **Edit Coming Soon Details** opens the same popup later.

When the product arrives, staff click **Mark as Arrival**: pre-booking ends and every variant with a price goes in stock. **Remove Coming Soon** does the same without putting anything in stock.

## What the API now sends

Every product card in every listing (home blocks, shop, category, brand, search, offers, new arrivals, refurbished, reels) and the product detail endpoint have one new field:

| Field | Type | Meaning |
| --- | --- | --- |
| `is_upcoming` | boolean | The product is coming soon |

These existing fields matter too:

| Field | Meaning for a coming soon product |
| --- | --- |
| `final_price` / `regular_price` (cards), variant prices (detail) | The **expected** price. No discount. |
| `is_stock` | Always false (`0`) |
| `is_prebook` | True when pre-booking is allowed |
| `booking_amount` | Booking money (on cards and on the detail endpoint) |

Example card:

```json
{
  "id": 2563,
  "product_name": "itel City 300i",
  "final_price": 25000,
  "regular_price": 25000,
  "is_stock": 0,
  "is_prebook": true,
  "booking_amount": 2000,
  "is_upcoming": true
}
```

**Order.** Coming soon products now come first, the newest product first among them, in the shop, category, brand, new arrivals, refurbished and offer listings, and in the home page category blocks. When the customer picks a price sort, the list follows price instead. Search keeps its relevance order. The website doesn't need to sort anything itself.

The shop listing's `product_badge` is now "Coming Soon" for these products. It never showed before, because of a bug in the API.

Ordering is unchanged and already safe: the cart and checkout accept a variant only when it is in stock or pre-bookable, so a coming soon product without pre-booking can't be ordered.

---

# Website changes

## 1. Types

Add the field wherever the product card and product detail types are declared:

```ts
is_upcoming?: boolean;
```

## 2. `src/utils/stock.ts`

Add a shared helper so cards, the product page and the sticky bar agree:

```ts
export const isUpcomingFlag = (value: unknown): boolean => value === true || value === 1 || value === "1" || value === "true";
```

A coming soon product must never show "Stock Out". Show "Coming Soon" instead (see below).

## 3. Product card: `src/Components/ReuseableComponent/CardMain.tsx`

Read `is_upcoming` the same way the card reads `is_prebook` (prop first, then `p?.is_upcoming ?? pd?.is_upcoming`).

**Price.** Today a pre-bookable card replaces the price with "৳ X (Booking Money)". For a coming soon product, show both:

```
৳ 25,000 (Expected)
Book for ৳ 2,000          ← only when is_prebook and booking_amount > 0
```

When `is_upcoming` is false, keep today's behaviour.

**Button.**

| `is_upcoming` | `is_prebook` | Button |
| --- | --- | --- |
| true | false | **Coming Soon**: grey, disabled, same style as "Stock Out" today |
| true | true | **Pre-book**: the normal gradient button that opens the cart modal |
| false | — | Unchanged ("Buy" or "Stock Out") |

**Badge.** Show a "Coming Soon" badge in the existing badge strip when `is_upcoming` is true, if the card doesn't already get one from the `badge` prop.

## 4. Product page: `src/Components/ReuseableComponent/ProductDetails/ProductDetails.tsx`

- Next to the price: "(Expected)" after the amount when `is_upcoming` is true.
- Under the title or price, a short "Upcoming" label.
- When pre-booking is on, the existing Booking Money row stays as it is.
- Buy buttons (both places that currently show "Stock Out", around lines 675 and 974):
  - upcoming and not pre-bookable: disabled **Coming Soon** instead of "Stock Out";
  - upcoming and pre-bookable: **Pre-book**, which works like the current pre-order flow.
- Hide the discount and "% OFF" for upcoming products; the API sends no discount for them anyway.

## 5. Sticky bar: `src/Components/ReuseableComponent/ProductDetails/StickyBottomBar.tsx`

Same rule for the label around line 514: `Coming Soon` (disabled) or `Pre-book` for upcoming products, otherwise unchanged. Show "(Expected)" next to the price.

## 6. Cart modal and checkout

No change needed. A pre-booked coming soon product already goes through the existing pre-order flow: the customer can pay just the booking money, and the order's full price is the expected price.

## How to test

1. In the POS, mark a product as Coming Soon with an expected price and pre-booking off. Its card shows "৳ X (Expected)", a Coming Soon badge and a disabled **Coming Soon** button. The product page shows the Upcoming label.
2. Edit the details and turn pre-booking on with booking money. The card shows "Book for ৳ Y" and a **Pre-book** button, and pre-booking from the product page works as before.
3. Mark it as Arrival. The card goes back to the normal price and **Buy**.
