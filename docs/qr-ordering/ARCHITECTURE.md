# ARCHITECTURE

Public QR checkout passes a nullable buyer into shared OrderService with a guest-only QR guard. Order creation, price snapshots, holds and payment remain transactional. Existing account checkout retains ownership. A separate signed route handles guest tracking.
