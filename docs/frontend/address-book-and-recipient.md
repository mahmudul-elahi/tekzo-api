# Address book and "send to someone else": frontend changes

The API changes are live on `tekzo-api`. This guide covers what the website needs to change.

## What changed

1. **Home and Office are fixed slots.** A customer can have at most **one** Home address and **one** Office address. They can edit or delete either one.
2. **Custom addresses are unlimited.** Any other address has type `other` and a name the customer types, such as "Mom's house" or "Gym" (up to 50 characters).
3. **Send to someone else.** A saved address can store a recipient's name and phone. At checkout the customer can also enter a different recipient for that one order.
4. **Orders keep their own copy** of the delivery address and recipient. Editing or deleting a saved address no longer changes past orders.

All endpoints below need the customer's bearer token. The base path is `/api/v1/customer`.

---

## 1. Address object

`GET /addresses` returns the list. It is sorted **Home first, then Office, then the other addresses, newest first**.

```json
{
  "data": [
    {
      "id": 31,
      "contact_id": 6573,
      "type": "home",
      "label": "Home",
      "street": "House 12, Road 5",
      "recipient_name": null,
      "recipient_phone": null,
      "is_default_shipping": true,
      "is_default_billing": false,
      "district_id": 1,
      "area_id": 14,
      "area_detail": "Dhaka-Dhanmondi-Dhanmondi-1209",
      "area": { "thana": "Dhanmondi", "postcode": "1209" },
      "shipping_charge": 70,
      "contact": { "...": "the customer" }
    },
    {
      "id": 40,
      "type": "other",
      "label": "Mom's house",
      "recipient_name": "Salma Begum",
      "recipient_phone": "+8801912345678",
      "...": "..."
    }
  ]
}
```

| Field | Meaning |
| --- | --- |
| `type` | **New.** `home`, `office` or `other`. Use this field for logic. |
| `label` | The name to display. It is always `Home` or `Office` for those types; for `other` it is the customer's own name. |
| `recipient_name`, `recipient_phone` | Who receives orders sent here. Both are `null` when the customer receives the order themselves. |

`GET /shipping-address` (the checkout picker) returns the same addresses in the same order, with `type` and `label` included.

### Suggested UI

- Show a **Home** card and an **Office** card at the top. When the customer has no address of that type yet, show an empty card with "Add Home address" or "Add Office address".
- Below them, list the `other` addresses, with an **"Add new address"** button that has no limit.
- The add/edit form needs a type picker (Home / Office / Other). When **Other** is picked, show a required "Address name" field.
- Hide or disable a Home or Office option the customer already has. The API refuses a second one anyway (see below).

---

## 2. Create and update an address

`POST /addresses` creates one; `PUT /addresses/{id}` updates one. Both take the same body.

```json
{
  "type": "other",
  "label": "Mom's house",
  "new_district_id": 1,
  "area_id": 14,
  "street": "House 7, Lane 3",
  "is_default_shipping": false,
  "is_default_billing": false,
  "recipient_name": "Salma Begum",
  "recipient_phone": "01912-345678"
}
```

| Field | Rule |
| --- | --- |
| `type` | Required: `home`, `office` or `other`. |
| `label` | Required when `type` is `other` (max 50 characters). Ignored for `home` and `office`. |
| `new_district_id`, `area_id`, `street` | Required, as before. |
| `recipient_name`, `recipient_phone` | Optional, but send **both or neither**. The phone must be a Bangladeshi mobile number; the API accepts `01912345678`, `01912-345678` or `+8801912345678` and stores `+8801912345678`. |
| `is_default_shipping`, `is_default_billing` | Optional. Setting one moves that default from the customer's other addresses to this one. |

To clear the recipient on an existing address, send `"recipient_name": null, "recipient_phone": null`.

Success returns `200` with `{ "message": "Address created successfully" }` or `"Address updated successfully"`.

### Errors to show

All return `422` with the usual `errors` object:

| Case | Field | Message |
| --- | --- | --- |
| A second Home address | `type` | `Your Home address is already saved. Edit that one instead.` |
| A second Office address | `type` | `Your Office address is already saved. Edit that one instead.` |
| `other` without a name | `label` | `Give this address a name, such as "Mom's house"` |
| Recipient name without phone | `recipient_phone` | `Enter the phone number of the person receiving the order` |
| Recipient phone without name | `recipient_name` | `Enter the name of the person receiving the order` |
| Invalid recipient phone | `recipient_phone` | `Enter a valid Bangladeshi mobile number for the recipient` |

> In the rare case where two requests race to create a second Home address, the losing request gets `422` with the same text in `message` and no `errors` object.

### Older format still accepted

The current website sends `"label": "home" | "office" | "others"` and no `type`. The API still accepts that and converts it: `others` becomes an `other` address named "Other". Please switch to `type` + `label`; the old format will be removed later.

---

## 3. Checkout: send this order to someone else

`POST /checkouts` takes two new optional fields:

```json
{
  "payment_method": "cod",
  "shipping_address_id": 31,
  "booking_amount_only": 0,
  "recipient_name": "Karim Uddin",
  "recipient_phone": "01812345678"
}
```

Who receives the order:

1. `recipient_name` + `recipient_phone` from the checkout request, if sent;
2. otherwise the recipient saved on the chosen address;
3. otherwise the customer themselves.

The rules and error messages are the same as for the address (send both or neither; it must be a valid Bangladeshi mobile number).

### Suggested UI

- Under the chosen address, show who will receive the order. Use the address's `recipient_name` and `recipient_phone`, or the customer's own name and phone when those are `null`.
- Add a "Send to someone else" toggle that shows name and phone fields, pre-filled with the address's recipient if it has one. Send them only when the toggle is on.
- Shipping charge still comes from the chosen address's area, so this doesn't change it.

---

## 4. Order result page

`GET /recent-order?invoice_number=…&token=…` (with the order's access token) has a new `recipient` field:

```json
"recipient": { "name": "Karim Uddin", "phone": "+8801812345678" }
```

It is `null` when the customer receives the order themselves. When it is set, show "Delivering to Karim Uddin, +8801812345678".

The `address`, `area` and `district` fields are now filled for every order placed from a saved address. Use them rather than `shipping_address`: they are the copy taken when the order was placed, while `shipping_address` reflects the saved address as it is now. `shipping_address` is still returned for older orders.

---

## Unchanged

- `GET /addresses/{id}`, `DELETE /addresses/{id}`, `GET /default-address` and `PATCH /default-address/{id}` work as before. `GET /addresses/{id}` now also returns `type`.
- Guest checkout (`/gust-buy-now`) has no recipient fields yet.
