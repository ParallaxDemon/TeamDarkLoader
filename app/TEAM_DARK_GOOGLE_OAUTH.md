# TeamDarkCore Google OAuth integration

This loader builds the latest `TeamDarkCore-release.aar` from
`ZayYadav/ParallaxSDK` branch `TeamDarkSDK` through
`.github/workflows/build-teamdark-sdk-loader.yml`.
The verified binary is packaged into the loader, uploaded with the release
APK, and committed to `app/libs/TeamDarkCore-release.aar` after successful
build verification.

## Google sign-in architecture

- TeamDarkCore delegates registered OAuth authorization pages to a trusted
  installed browser's Android Auth Tab. Do **not** attempt to load Google
  account credentials inside `android.webkit.WebView`: Google disallows it.
- Google OAuth authorization URL must be HTTPS at
  `accounts.google.com/o/oauth2/v2/auth` or
  `accounts.google.com/o/oauth2/auth`. A state parameter must be present.
- The redirect must be a custom scheme declared in the guest Android manifest
  and resolvable to the same installed virtual package. The SDK validates
  scheme/authority/path, fixed redirect parameters, and OAuth state.
- Success returns an **authorization code** to the original requesting app.
  Provider errors are returned to the app for user-facing error handling.
  The SDK does not read passwords/cookies, manufacture Google tokens, or
  replace a provider's callback endpoint.
- Host package `com.team.dark` and the **actual APK signing SHA-1/SHA-256**
  must be registered with an Android OAuth client in the application's own
  Google Cloud project where the relevant Google API requires it.
- Android client custom-URI redirect support may need to be explicitly enabled
  in the Google Cloud client advanced configuration. Prefer Credential Manager /
  Google Identity Services for a new native sign-in experience.
- No other application's package, signing certificate, Google client ID, or
  Play Integrity result can be imitated by this SDK.

## Build

Run the existing GitHub Actions workflow **Build TeamDark SDK + Loader**
against `TeamDarkLoader`. It rebuilds the SDK, checks the actual OAuth
bridge classes and manifest entry inside the AAR, runs the loader debug build,
then builds/verifies the signed release APK.

If the SDK repository is private, configure the repository's
`PARALLAX_SDK_READ_TOKEN` Actions secret with read-only access to
`ZayYadav/ParallaxSDK`. For a public SDK repository this secret is not
required. Keep tokens, OAuth client secrets and release-signing passwords out
of source control.

The SDK OAuth bridge does not replace the loader's existing license key
authentication. A Google account cannot automatically unlock that license
without explicitly adding a server-side Google identity to license association.

## Verified SDK build

TeamDarkSDK source commit `b2100929765740cb091b24b4289f4658620ddd52`
passed [TeamDarkCore release AAR build](https://github.com/ZayYadav/ParallaxSDK/actions/runs/39441098431).
This loader build always checks out the newest selected SDK ref and embeds the
AAR produced from that checkout, not a stale previously downloaded binary.

## In-app Chrome Auth Tab preference (October 2026)

The updated SDK prefers stable Chrome when it advertises Android Auth Tab
for a registered Google OAuth authorization request. On supported Android
phones, this is an **in-app authentication tab**, not a separate browser
navigation task and not an Android `WebView` under the host app's control.
Google owns the email/password fields, passkeys and browser cookies.
The SDK only relays an exact, state-validated callback to the requesting
virtual app. Do not override user agents, inject scripts or intercept tokens.

In particular, a third-party game such as BGMI must still authorize its own
Google OAuth client/package/signing configuration. A valid Google account
sign-in does not, by itself, grant the SDK permission to exchange a BGMI
authorization code or log in to BGMI. Native Google Play services login
follows the existing trusted-provider IntentSender routing.

SDK source update: `f959d32bc627a68d8d4f9eefe882fc5362e19930`.

## Google Login security audit — 2026-10-20

The SDK integration now consumes additional Google callback validation:
- Reject duplicate `client_id`, `redirect_uri`, `response_type`, `state`, `code` or `error` parameters when relevant.
- Fail closed on unknown or browser verification-failed result codes.
- Ensure native/browser result targets match the originating virtual package.
- Log only Google flow stage/result metadata (no email/password, OAuth code, state, URL, or tokens).

**Functional constraint:** A browser Auth Tab does not grant BGMI's OAuth client credentials, signing identity, package name, Google Play Integrity or native login permissions to the host. This release is not a claim of successful BGMI Google Login; validate only with the authorized app/client on a real phone.

Audit report: `ParallaxSDK/TeamDarkSDK/BLACK-OPNE/GOOGLE_LOGIN_AUDIT_2026-10-20.md`.
SDK target commit: `b34e514b17bd34ecefa2c1c738e16148ec3bdeed`.
