# konnek webhooks for SuiteCRM

Start a konnektor in [konnek](https://konnek.de/en/contact/) whenever something happens to a record in SuiteCRM.

The add-on watches the modules you pick (Accounts, Contacts, Leads, Cases, …) for five events:
**created**, **updated**, **deleted**, **linked** and **unlinked**. For each one it sends a JSON
message with the whole record to your konnek address.

- **Only what you ask for.** Logic hooks are added only to modules that have an active subscription.
- **Doesn't slow SuiteCRM down.** Each message goes into a queue and is sent by a background PHP process.
- **Signed and authenticated.** Every message carries a `Bearer` key and a `Konnek-Signature` HMAC-SHA256
  header. Each one also has its own `Konnek-Delivery-Id`, so if a message is sent twice konnek accepts it only once.
- **Keys renew themselves.** When konnek asks for a new key, the add-on fetches it and stores it.
- **Failures you can see.** Admin › konnek › Webhook deliveries lists every failed message with a reason
  (timeout, refused, too large, unreachable, …). You can send it again with one click.
- **Passwords stay out.** Password, encrypted and sensitive fields are never sent.

Requires SuiteCRM 8 (Community Edition), with PHP `curl` and `exec()` enabled. Install it through
Admin › Module Loader.
