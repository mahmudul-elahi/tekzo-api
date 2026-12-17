# Contact form: how it reaches the POS

The website's contact form sends each message to `tekzo-api`. The API saves it, and staff read it in the POS under **Contact Messages**. The website does not need any change; it already calls this endpoint from `src/Components/Contact/actions.ts`. This guide is the reference for that endpoint, for when the form is restyled, moved or rebuilt.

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
| `email` | yes | Up to 100 characters. Disposable email addresses (mailinator and the like) are refused. |
| `subject` | yes | Up to 190 characters. |
| `message` | yes | Text, up to 10,000 characters. |

```json
{
  "name": "Rahim Uddin",
  "email": "rahim@example.com",
  "subject": "Warranty for my iPhone 15",
  "message": "I bought it last month. How do I claim the warranty?"
}
```

The API does not check that `email` looks like an email address. Check its format in the form (`<input type="email">` is enough), or staff will get messages they cannot reply to.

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
  "message": "The email field is required. (and 1 more error)",
  "errors": {
    "email": ["The email field is required."],
    "message": ["The message field is required."]
  }
}
```

| Case | Message on the field |
| --- | --- |
| Field empty | `The name field is required.` (likewise for each field) |
| Too long | `The subject field must not be greater than 190 characters.` |
| Disposable email | `Disposable email addresses are not allowed.` |

Show each message under its field. Keep what the visitor typed so they can fix it and send again.

---

## 4. Too many messages: `429`

Each visitor IP can send **10 messages a minute**. The eleventh within that minute gets `429 Too Many Requests`, and the `Retry-After` header gives the seconds to wait.

Suggested text: "You've sent several messages in a row. Please wait a minute and try again." Also disable the submit button while a request is in flight, so a double click doesn't send the message twice.

---

## 5. Checklist for a rebuilt form

- [ ] Four fields, with these exact names: `name`, `email`, `subject`, `message`.
- [ ] Posted from the server (server action or route handler), not from the browser.
- [ ] Email format checked in the form.
- [ ] Field errors from a `422` shown under each field, and the input kept.
- [ ] A friendly message for `429`.
- [ ] Submit button disabled while sending; the form cleared after a `200`.
- [ ] Sent one test message, and found it as **New** in the POS under Contact Messages.
