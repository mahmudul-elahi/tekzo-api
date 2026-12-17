# Contact form: how it reaches the POS

The website's contact form sends each message to `tekzo-api`. The API saves it, and staff read it in the POS under **Contact Messages**. The website calls this endpoint from `src/Components/Contact/actions.ts`. This guide is the reference for that endpoint, for when the form is restyled, moved or rebuilt.

## How a message travels

1. The visitor fills in the form on the website.
2. The website's server action posts it to `POST /api/v1/contacts` on `tekzo-api`.
3. `tekzo-api` checks the fields and saves the message in the shared database (table `contact_us`). Every new message has the status **New**.
4. In the POS, staff open **Contact Messages** in the sidebar. They can search, filter by New or Read, open a message, mark it read or unread, reply by email, and delete it. Opening a message marks it read.

---

## 1. Endpoint

```
POST /api/v1/contacts
Content-Type: application/json
Accept: application/json
```

No customer login is needed. Send it from the Next.js server (the server action), not from the browser, so that the API sees the visitor's IP through the internal token. The rate limit (section 4) is counted per visitor IP.

### Body

| Field | Required | Rules |
| --- | --- | --- |
| `name` | yes | Up to 100 characters. |
| `phone` | yes | A Bangladeshi mobile number. `01711223344`, `8801711223344` and `+8801711223344` are all accepted, and it is saved as `+8801711223344`. |
| `email` | no | A valid email address, up to 100 characters. Disposable addresses (mailinator and the like) are refused. Send it empty or leave it out when the visitor skips it. |
| `subject` | no | Up to 190 characters. |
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

---

## 2. Success: `200`

```json
{
  "data": "Message send successfully"
}
```

The text is in `data`, not `message`. The current action reads `data.message`, gets nothing, and falls back to its own text, "Message sent successfully!". Keep a fallback like this, or show your own thank-you text.

---

## 3. Validation errors: `422`

Laravel's standard shape: `errors` has one list of messages per field.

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
| Too long | `The subject field must not be greater than 190 characters.` |
| Disposable email | `Disposable email addresses are not allowed.` |

Show each message under its field. Keep what the visitor typed so they can fix it and send again.

---

## 4. Too many messages: `429`

Each visitor IP can send **10 messages a minute**. The eleventh within that minute gets `429 Too Many Requests`, and the `Retry-After` header gives the seconds to wait.

Suggested text: "You've sent several messages in a row. Please wait a minute and try again." Also disable the submit button while a request is in flight, so a double click doesn't send the message twice.

---

## 5. Checklist for a rebuilt form

- [ ] Five fields, with these exact names: `name`, `phone`, `email`, `subject`, `message`. Only `name`, `phone` and `message` are required.
- [ ] Posted from the server (server action or route handler), not from the browser.
- [ ] Phone input uses `type="tel"`; email input uses `type="email"` without `required`.
- [ ] Field errors from a `422` shown under each field, and the input kept.
- [ ] A friendly message for `429`.
- [ ] Submit button disabled while sending; the form cleared after a `200`.
- [ ] Sent one test message, and found it as **New** in the POS under Contact Messages.
