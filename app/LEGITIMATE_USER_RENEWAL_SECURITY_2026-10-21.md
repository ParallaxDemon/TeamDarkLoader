# Loader integration — legitimate-user-safe SDK v4 renewal audit

Build the latest `ZayYadav/ParallaxSDK:TeamDarkSDK` AAR in the Loader
release workflow and package the resulting `libTeamDarkCore.so`.

Fixes verified by SDK source audit:

- Existing server-authenticated *same license* native lease survives a
  temporary connect/DNS/timeout or HTTP 429/500/502/503/504 failure
  while a fresh ECDSA/AES-GCM activation is attempted. It is never
  extended without successful signed server approval, and expires
  at its original scheduled time if the panel remains unavailable.
- Revalidate normally with a fresh native nonce; cryptographic
  rejection, revoked license, different key, expired lease or real
  signing mismatch still denies access.
- The PHP panel retains an earlier unexpired server session through
  a lost/late renewal response, never beyond the original <=300-second
  expiry. If an operation must be immediately revoked, its backend must
  consult the latest license/device status.
- JNI reads the actual host PackageManager in virtual guest processes
  rather than virtual guest identity; feature expiry and native signing
  policy are still enforced. Signer checks are periodically refreshed
  rather than repeated on every UI callback.
- Case-only differences in input license keys no longer reset a
  still-authorized key.
- Only SDK v4 with signed v3 activation and per-license native grants
  may activate. Features remain OFF without a valid signed grant.

**Test matrix on real Android phones**: healthy network, mobile-data
handoff, airplane mode during renewal, 429/503, actual expired/revoked
license, wrong APK signing cert, malformed signature, virtual guest
Facebook/Google/Twitter callback, background/Doze, and clock drift.

**Production blockers**: update live PHP hosting separately from GitHub,
migrate specific signing/package bindings, rotate previously disclosed
release JKS and activation key without breaking the update chain, and
cryptographically verify any separately downloaded runtime executable
artifacts. No code can guarantee zero tampering on a device controlled
by an attacker.

The SDK never extracts personal photos, files, contacts, passwords or
phone numbers for a security incident; server audit logs contain
only licensing events and bounded technical metadata.
