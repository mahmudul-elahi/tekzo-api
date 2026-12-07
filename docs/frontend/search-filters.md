# Search page filters: `GET /api/v1/search`

This answers the report "`GET /api/v1/search`: filters are ignored".

**Status (7 December 2026):** fixed and live on the production API.
**Website:** no API-related code changes needed. The response shape is the same.

## Request

`GET /api/v1/search?query=iphone&brand=apple&stock=in_stock&max_price=50000&sort_by=price_asc&page=1`

| Parameter | Values | Rule |
| --- | --- | --- |
| `query` | text, at least 2 characters | Matching is unchanged |
| `brand` | brand slug | Only this brand |
| `category` | category slug | Only this exact category, **not** its sub-categories |
| `stock` | `in_stock`, `out_of_stock` | Matches `is_stock` |
| `min_price`, `max_price` | number | Compared with `final_price`, inclusive |
| `sort_by` | `price_asc`, `price_desc` | Without it, the most relevant products come first |
| `page`, `per_page` | number | `per_page` is 12 by default and 48 at most |

- Filters combine with AND.
- Empty and unknown values of `stock`, `sort_by` and the prices are ignored. An unknown `brand` or `category` slug returns no products.
- Products without a price (`final_price: 0`) never match a price filter.

## Response

```json
{
  "data": {
    "data": [
      {
        "id": 1,
        "product_name": "iPhone 16",
        "final_price": 77500,
        "is_stock": true,
        "brand": { "id": 40, "name": "Apple", "slug": "apple" },
        "category": { "id": 73, "name": "iPhone", "slug": "iphone" }
      }
    ],
    "pagination": { "total": 23, "per_page": 12, "current_page": 1, "last_page": 2 }
  }
}
```

The example is shortened. Each product has the same fields as in `/shops`.

- **`pagination.total` counts the filtered results**, so "N items" and the page links are correct.
- **`brand` is now filled in** (`id`, `name`, `slug`).
- **Price sorts put sold-out products last**, as in `/shops`. Don't sort or filter the results again in the website.
- **At most 1,000 matches** are considered per search.

### Query shorter than 2 characters

The response has a different shape and no `pagination`. This is unchanged, so keep handling it:

```json
{ "data": { "products": [], "seoData": null } }
```

## `/search` or `/shops?search=`

They return different results on purpose.

| | `/search?query=` | `/shops?search=` |
| --- | --- | --- |
| Use for | The search results page | Narrowing a list on the shop page |
| Looks at | Name, headline, short description, brand, category | Product name only |
| Typos | Forgiven | Not forgiven |
| "iphone" | 104 products, including cases and chargers | 23 products |

## Check on the website

Totals for "iphone" on 7 December 2026. They change as stock and prices change.

| Page | Expected |
| --- | --- |
| `/search?query=iphone` | 104 items |
| `…&stock=in_stock` | 95, all in stock |
| `…&stock=out_of_stock` | 9, all sold out |
| `…&brand=apple` | 23, all Apple |
| `…&category=iphone` | 18, no phone cases |
| `…&min_price=100000` | 10 |
| `…&max_price=50000` | 86 |
| `…&sort_by=price_asc` | Prices go up, sold-out products last |

Also check that changing a filter goes back to page 1, and that page 2 keeps the filters.

Related guide: [catalog-listing-filters.md](catalog-listing-filters.md) for the shop, brand, category, new-arrival and used-device pages.
