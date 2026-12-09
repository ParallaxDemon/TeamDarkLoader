# TeamDarkLoader: current SDK v4 and server-only feature entitlements

The NoRule release workflow fetches latest `ZayYadav/ParallaxSDK` branch
`TeamDarkSDK`, rebuilds `TeamDarkCore-release.aar`, compiles the release
host APK, and verifies signing and embedded native libraries.

Current Panel accepts **only SDK v4**, using signed/encrypted API v3 wire
protocol. V1/V2/V3 legacy SDK activations are denied. The Panel's old
CryptoHelper and fallback request parsing were removed.

Each license separately controls NOVA floating window, Facebook Login
bridge, Twitter/X Login bridge and Google Login bridge. All flags are OFF
until a server-signed native ECDSA capability grant permits an individual
feature. The authorization grant expires after at most 300 seconds and
is bound to the current installed app signer and Android Keystore proof.
This does not change any third-party application's own OAuth credentials,
its Google/BGMI registration or official Play Integrity requirements.

The new owner/admin-only `Security Breaches` Panel button displays and
exports scoped *server-observed* activation failures. It never copies
the user's photos/files/contacts/phone numbers from devices.

**Deployment blockers:** GitHub Panel edits must be deployed onto the live
server; update current license records to SPECIFIC package + signer
SHA-256, maintain current backend private keys securely, and rotate the
publicly leaked NoRule release signing credentials and embedded license key.

A passing build alone does not guarantee native grant or Google Login behavior
on actual phones. Test real devices and signed responses before distribution.
