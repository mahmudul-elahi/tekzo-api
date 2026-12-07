# Catalog listings: frontend changes

This answers the "Catalog listing API: filter, sort and total issues" report (B1 to B12) and lists what the website needs to change.

**Status (7 December 2026):** live on the production API and on the dev API (`http://192.168.68.63:8000/api/v1`). The current website keeps working until you make these changes.

## What to change

| # | Task | Where |
| --- | --- | --- |
| 1 | Send `search` to the listing endpoints and remove the `/search-products` workaround | `shop/page.tsx`, `brands/[slug]/page.tsx`, `categories/[slug]/page.tsx` |
| 2 | Stop filtering new arrivals in the website, and send `search` | `new-arrival-products/page.tsx`, `getNewArrivalProducts` |
| 3 | Send stock, price and sort for used devices | `used-device/page.tsx`, `UsedDeviceClient.tsx` |
| 4 | Handle sold-out used devices | `UsedDeviceClient.tsx`, `Card.tsx` |
| 5 | Read `categories` instead of `categoryes` | `used-device/page.tsx` |
| 6 | Page through refurbished products | `refurbished/page.tsx`, `RefurbishedProductGrid.tsx` |
| 7 | Clear the new-arrival and refurbished caches | `api/revalidate/route.ts` |

---

## 1. Filters

| Key | Values | Rule |
| --- | --- | --- |
| `search` | text | Product name contains it, ignoring case. Only the first 100 characters are used. |
| `brand` | brand slug | Only this brand |
| `category` | category slug | Only this exact category, **not** its sub-categories |
| `stock` | `in_stock`, `out_of_stock` | Matches `is_stock` |
| `min_price`, `max_price` | number | Compared with the returned `final_price`, inclusive |
| `sort_by` | `price_asc`, `price_desc` | `newest` also works on `/pre-owneds` |
| `page`, `per_page` | number | `per_page` is 12 by default and **48 at most** |

Empty values are ignored, and so are prices that aren't numbers.

| Endpoint | Supported filters | Paginated |
| --- | --- | --- |
| `/shops` | all | yes |
| `/new-arrival-products` | all | yes |
| `/refurbisheds` | all | yes |
| `/pre-owneds` | all | yes |
| `/category/{slug}/products` | all except `category`. Includes sub-categories of `{slug}`. | yes |
| `/brand/{slug}/products` | all except `brand` | yes |
| `/flash-sales` | all | no, always the full list |

### What you can rely on

- Every returned item matches every filter sent.
- `pagination.total` counts all matching items, on all pages.
- `in_stock` total + `out_of_stock` total = total without a stock filter.
- `/shops`, `/new-arrival-products`, `/refurbisheds` and `/flash-sales` items now include `brand` (`id`, `name`, `slug`).

### Price sorting: sold-out products come last

With `price_asc` or `price_desc`, in-stock products come first in price order, then sold-out products in price order. Products without a price come last in their group. This is intended: **don't sort the list again in the website**, or sold-out items will mix back in.

For one continuous price order, send `stock=in_stock` as well.

### Products without a price

A product with no price yet has `final_price: 0`. It never matches `min_price` or `max_price`. Keep showing "Price coming soon".

---

## 2. Search on shop, brand and category pages

These pages call `getSearchProducts()` and `refineProducts()` when a search term is set, which gives one page without pagination. They already pass `search` to the listing request, so use that response directly:

```tsx
// shop/page.tsx
const [shopProducts, brands, categories] = await Promise.all([
  getShopProducts(buildShopQuery({ /* same params as now, including search */ })),
  getBrands(),
  getCategories(),
]);
```

Do the same in the brand and category pages: use `baseProduct` as `product`, and show its pagination. Then delete `refineProducts` and `getSearchProducts` if nothing else uses them. The header search keeps using `/search-products`.

**Different matching:** listing search only looks at the product name and doesn't correct typos. The header search also looks at brand, category and description.

## 3. New arrivals

```tsx
// before
const displayProducts = filterAndSortProducts(products, currentFilters);

// after
const displayProducts = products;
```

Add `search` to `currentFilters` and to `getNewArrivalProducts` (`setIf(query, "search", filterParams.search)`).

Without `sort_by`, the newest products come first.

**Keep `filterAndSortProducts` in `shop/offer/[slug]/page.tsx`.** `/offer/{slug}/products` wasn't part of this work and still ignores filters. On `flash-sale/page.tsx` you can remove it, because the API now filters.

---

## 4. Used devices (`/pre-owneds`)

The page only sends `page`, `brand`, `category` and `search`, then filters the 12 loaded items in `UsedDeviceClient`. Send everything, and remove the filtering and sorting in `UsedDeviceClient`:

```tsx
buildUsedDeviceQuery({
  page: currentPage,
  brand: selectedBrand,
  category: selectedCategory,
  search: searchTerm,
  min_price: minPrice,
  max_price: maxPrice,
  stock,
  sort_by: sortBy,
})
```

`buildUsedDeviceQuery` drops these keys today, so add `min_price`, `max_price`, `stock` and `sort_by` to it (and to `UsedDeviceQueryInput`).

Each card is one product with several used units. The card now always shows the **cheapest available unit**, or the cheapest sold unit when all are sold.

```json
{
  "id": 469,
  "product_name": "iPhone 13",
  "final_price": 41500,
  "is_stock": true,
  "total_pre_owned": 2,
  "price_range": { "min": 41500, "max": 42000 }
}
```

| Field | Before | Now |
| --- | --- | --- |
| `final_price`, `product_image` | Any unit, could change per request | The unit described above, the same for every request |
| `is_stock` | Always `true` | `true` if at least one unit is available |
| `total_pre_owned` | Included sold units | Available units only. **`0` when sold out.** |
| `price_range` | Included sold units | Available units, or all units when sold out |
| Order | Apple first | In stock first, then Apple. `newest` ignores stock. |

**Most products are sold out:** 22 of 29 in the current data. Check that the card shows "Stock Out" when `is_stock` is `false`, and hide "Quantity: 0". If sold-out devices shouldn't be listed at all, send `stock=in_stock` by default.

### `categories`

Read `result.categories`. The misspelled `categoryes` is still returned with the same content. Tell the backend team once you've switched, so it can be removed later.

---

## 5. Refurbished (`/refurbisheds`)

- **The empty list is a data issue, not an API bug.** The three iPhones are marked refurbished but switched off for online sale in the POS. They come back when the shop team switches them on.
- **`per_page=100` returns 48 at most.** Use normal pagination with the filters above, or load pages until `current_page === last_page`.

## 6. Cache

`getNewArrivalProducts` and `getRefurbishedProducts` are cached with `revalidate: false`, but `/api/revalidate` never clears their tags, so new prices may not show on those pages. Add this to the `product` case:

```ts
revalidateTag("new-arrival-products", "max");
revalidateTag("refurbisheds", "max");
```

`getFlashSaleData` has a similar mismatch: it uses the tag `offer`, while the route clears `offers`. Use `offers` in both.

The listing caches need clearing after every API change like this one, or the site keeps showing old results. To do it by hand, send `POST /api/revalidate` with the secret for each of these types: `product`, `shop`, `category`, `brand`, `offer`, `used-device`.

The POS now asks the website to refresh **after** a product change is saved, so a refresh no longer picks up the old price.

## 7. Opening the dev site by LAN address

The dev API now accepts requests from `http://192.168.x.x:3000`. Production CORS is unchanged.

---

## Report answers

| # | Result |
| --- | --- |
| B1 | Fixed. New arrivals support all filters, sorting and search. |
| B2, B3 | Fixed. Variants with a ৳0 placeholder price were matching `max_price`. |
| B5 | Fixed. The filter used the price before discount. |
| B6 | Fixed. The sort counted sold-out variants that the card doesn't show. |
| B4, B7 | Fixed. See section 4. The ৳159,990 OnePlus is a sold unit with a price the shop team should check. |
| B8 | Fixed. Filters and sorting work. The full list is always returned, so there is no `pagination`. |
| B9 | Fixed. `search` works on all listings. |
| B10 | Data, not a bug. The `per_page` limit of 48 is intended. |
| B11 | `categories` added, `categoryes` kept for now. |
| B12 | Fixed for development. |

## Checklist

- [ ] `/shop?search=pro` shows more than one page, and the total matches
- [ ] `/new-arrival-products?brand=apple` shows Apple products
- [ ] `/brands/apple?max_price=50000` shows nothing above ৳50,000
- [ ] `/categories/iphone?max_price=50000` shows the empty state (no iPhone is that cheap right now)
- [ ] Price sorting continues correctly on page 2, with sold-out items last
- [ ] `/used-device?stock=in_stock` and `?stock=out_of_stock` add up to the full total
- [ ] Sold-out used devices show "Stock Out" and no "Quantity: 0"
