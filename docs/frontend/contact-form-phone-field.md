# Contact form: add a phone field, make email optional

The contact form endpoint (`POST /api/v1/contacts`) has new rules. The website form must change to match them, or messages will be refused. The full endpoint reference is in [contact-form.md](contact-form.md).

## What changed in the API

| Field | Before | Now |
| --- | --- | --- |
| `name` | required | required (no change) |
| `phone` | did not exist | **required**: a Bangladeshi mobile number |
| `email` | required | **optional**; when given, it must be a valid address |
| `subject` | required | **optional** |
| `message` | required | required (no change) |

- `phone` accepts `01711223344`, `8801711223344` or `+8801711223344`, and is saved as `+8801711223344`.
- A wrong phone number gets a `422` with this error on `phone`: `Enter a valid Bangladeshi mobile number (01XXXXXXXXX).`
- An empty `email` or `subject` (`""`) counts as not given.

> **Order of release:** the current form sends no `phone`, so once this API is live every message from the current form is refused. Ship the website change together with the API deploy.

---

## 1. `src/types/props/content.ts`

Add `phone` to `ContactFields`:

```ts
export type ContactFields = {
  name: string;
  phone: string;
  email: string;
  subject: string;
  message: string;
};
```

## 2. `src/Components/Contact/actions.ts`

Send `phone` with the rest:

```ts
const payload = {
    name: formData.get("name"),
    phone: formData.get("phone"),
    email: formData.get("email"),
    subject: formData.get("subject"),
    message: formData.get("message"),
};
```

## 3. `src/Components/Contact/ContactForm.tsx`

**a. State:** add `phone: ""` to the initial `useState<ContactFields>` and to the reset inside the `useEffect`:

```ts
setFields({ name: "", phone: "", email: "", subject: "", message: "" });
```

**b. Layout:** suggested order:

```
[ Your Name *        ] [ Phone Number *     ]
[ Email (optional)   ] [ Subject (optional) ]
[ Your Message *                            ]
```

**c. Phone input:** goes next to Your Name, in the same grid row, using the same classes as the other inputs:

```tsx
<div className="flex flex-col gap-1.5">
  <label className="text-xs font-bold uppercase tracking-wider text-gray-700">
    Phone Number <span className="text-primary">*</span>
  </label>
  <input
    type="tel"
    name="phone"
    required
    inputMode="tel"
    autoComplete="tel"
    value={fields.phone}
    onChange={handleChange}
    placeholder="e.g. 01711223344"
    className="...same classes as the name input..."
  />
  {nodeOf(rec(state.errors)?.phone && (
    <p className="text-xs font-semibold text-red-500 mt-0.5">
      {nodeOf(itemAt(rec(state.errors)?.phone, 0))}
    </p>
  ))}
</div>
```

**d. Email:** remove `required` from the input, and change the red `*` to an "optional" hint:

```tsx
Email Address <span className="text-gray-400 normal-case font-medium tracking-normal">(optional)</span>
```

Keep `type="email"`, so the browser still checks the format when something is typed.

**e. Subject:** same as email. Remove `required` and show "(optional)" instead of `*`.

**f. Error lines:** only `name` and `email` show their errors today. Add the same error line under **phone**, **subject** and **message**, so a `422` on any field is visible.

---

## 4. Check before release

- [ ] Sending name + phone + message only (no email, no subject) succeeds.
- [ ] A phone like `12345` shows "Enter a valid Bangladeshi mobile number (01XXXXXXXXX)." under the phone field, and the typed text stays.
- [ ] An email like `abc` is stopped by the browser, or shows the API's error under the email field.
- [ ] The test message appears in the POS under **Contact Messages** with its phone number.
