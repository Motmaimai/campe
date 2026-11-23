# GUEST CHECKOUT

Cart remains isolated by branch and location inside the Laravel session. Scanning another location uses its separate cart. Guest checkout shows safe location, summary, optional name/note and payment method. Checkout HMAC binds the scan, the session and the locked idempotency key.
