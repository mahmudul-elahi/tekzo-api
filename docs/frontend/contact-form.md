# Contact form: phone number required, email optional

The website's contact form sends each message to `tekzo-api`. The API saves it, and staff read it in the POS under **Contact Messages**.

The API rules have changed, and **the API change is already live**. The current website form doesn't send a phone number, so every message from it is refused until the website change below ships.

Part A lists what to change on the website. Part B is the full reference for the endpoint. Part C covers the same change on **salamatinnovation.com**, whose form posts to `salamat-api` with the same rules.

## What changed

| Field | Before | Now |
| --- | --- | --- |
| `name` | required | required (no change) |
| `phone` | did not exist | **required**: a Bangladeshi mobile number |
| `email` | required | **optional**; when given, it must be a valid address |
| `subject` | required | **optional** |
| `message` | required | required (no change) |

## How a message travels

1. The visitor fills in the form on the website.
2. The website's server action (`src/Components/Contact/actions.ts`) posts it to `POST /api/v1/contacts` on `tekzo-api`.
3. `tekzo-api` checks the fields and saves the message in the shared database (table `contact_us`). Every new message has the status **New**.
4. In the POS, staff open **Contact Messages** in the sidebar. They can see the phone number, search by it, filter by New or Read, open a message, mark it read or unread, reply by email, and delete it. Opening a message marks it read.

---

# Part A: Website changes

## A1. `src/types/props/content.ts`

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

## A2. `src/Components/Contact/actions.ts`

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

## A3. `src/Components/Contact/ContactForm.tsx`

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

**c. Phone input:** put it next to Your Name, in the same grid row, with the same classes as the other inputs:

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

**d. Email:** remove `required` from the input, and replace the red `*` with an "optional" hint:

```tsx
Email Address <span className="text-gray-400 normal-case font-medium tracking-normal">(optional)</span>
```

Keep `type="email"`, so the browser still checks the format when something is typed.

**e. Subject:** same as email. Remove `required` and show "(optional)" instead of `*`.

**f. Error lines:** only `name` and `email` show their errors today. Add the same error line under **phone**, **subject** and **message**, so a `422` on any field is visible.

## A4. Check before release

- [ ] Sending only name, phone and message (no email, no subject) succeeds.
- [ ] A phone like `12345` shows "Enter a valid Bangladeshi mobile number (01XXXXXXXXX)." under the phone field, and the typed text stays.
- [ ] An email like `abc` is stopped by the browser, or shows the API's error under the email field.
- [ ] The submit button is disabled while sending, and the form clears after a `200`.
- [ ] The test message appears in the POS under **Contact Messages**, as **New** and with its phone number.

---

# Part B: API reference

## B1. Endpoint

```
POST /api/v1/contacts
Content-Type: application/json
Accept: application/json
```

No customer login is needed. Send the request from the Next.js server (the server action), not from the browser. That way the API sees the visitor's IP through the internal token. The rate limit (B5) is counted per visitor IP.

## B2. Body

| Field | Required | Rules |
| --- | --- | --- |
| `name` | yes | Up to 100 characters. |
| `phone` | yes | A Bangladeshi mobile number. `01711223344`, `8801711223344` and `+8801711223344` are all accepted, and it is saved as `+8801711223344`. |
| `email` | no | A valid email address, up to 100 characters. Disposable addresses (mailinator and the like) are refused. Send it empty or leave it out when the visitor skips it. |
| `subject` | no | Up to 190 characters. Send it empty or leave it out when skipped. |
| `message` | yes | Text, up to 10,000 characters. |

```json
{
  "name": "Rahim Uddin",
  "phone": "01711223344",
  "email": "rahim@example.com",
  "subject": "Warranty for my iPhone 15",
  "message": "I bought it last month. How do I claim the warranty?"
}
```

## B3. Success: `200`

```json
{
  "data": "Message send successfully"
}
```

The text is in `data`, not `message`. The current action reads `data.message`, gets nothing, and falls back to its own text, "Message sent successfully!". Keep a fallback like this, or show your own thank-you text.

## B4. Validation errors: `422`

This is Laravel's standard shape: `errors` has one list of messages per field.

```json
{
  "message": "Enter a valid Bangladeshi mobile number (01XXXXXXXXX). (and 1 more error)",
  "errors": {
    "phone": ["Enter a valid Bangladeshi mobile number (01XXXXXXXXX)."],
    "message": ["The message field is required."]
  }
}
```

| Case | Message on the field |
| --- | --- |
| Required field empty | `The name field is required.` (likewise for `phone` and `message`) |
| Phone not a Bangladeshi mobile | `Enter a valid Bangladeshi mobile number (01XXXXXXXXX).` |
| Email not an address | `The email field must be a valid email address.` |
| Disposable email | `Disposable email addresses are not allowed.` |
| Too long | `The subject field must not be greater than 190 characters.` |

Show each message under its field. Keep what the visitor typed, so they can fix it and send again.

## B5. Too many messages: `429`

Each visitor IP can send **10 messages a minute**. The eleventh within that minute gets `429 Too Many Requests`, and the `Retry-After` header gives the seconds to wait.

Suggested text: "You've sent several messages in a row. Please wait a minute and try again."

---

# Part C: salamatinnovation.com (`salamat-website`)

The salamatinnovation.com contact form posts to `POST /api/v1/contacts` on **`salamat-api`**. Its messages land in the same `contact_us` table and the same POS inbox.

Since 17 Dec 2026, `salamat-api` has **the same rules as Part B**: same fields, same `422` messages, and the same `429` after 10 messages a minute. The change is live. Almost all spam came in through this form, so the phone requirement shuts it out. Until the website change below ships, the form refuses every message, because it doesn't send a phone number.

The files are JavaScript, not TypeScript. Otherwise the change is the same as Part A.

## C1. `src/Components/Contact/actions.js`

Add `phone` to `payload`, exactly as in A2.

Optionally, show the `429` text from B5 when `error.status === 429`. Without it, the visitor sees the API's own "Too Many Attempts." message.

## C2. `src/Components/Contact/ContactForm.jsx`

1. Add `phone: ""` to the `useState` initial value and to the `setFields(...)` reset in the `useEffect`.
2. Add the phone input from A3c next to **Your Name**. Reuse the exact `className` of the name input.
3. **Email:** remove `required` and show "(optional)" instead of the red `*`, as in A3d.
4. **Subject:** remove `required` and show "(optional)" instead of the red `*`.
5. Add the error line under **phone**, **subject** and **message**. Today only `name` and `email` show their errors.

There is no `content.ts` type to update on this site.

## C3. Check before release

Run the A4 checklist on salamatinnovation.com/contact-us.
