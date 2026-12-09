# TeamDark floating controls — Loader integration

The Loader's existing GitHub Actions integration builds a fresh `TeamDarkCore-release.aar`
from `ParallaxSDK/TeamDarkSDK` and integrates it in `app/libs` before
building and signing the release APK.

## SDK overlay

The newly integrated SDK attaches a draggable, compact "P" control bubble
only to virtual app activities. Tap to open a compact Android-native card
with:

- 120 Hz display refresh preference (only supported modes; not an app FPS hack).
- Keep screen awake for the active virtual activity.
- Quiet/collapsed bubble opacity.
- Reset the panel-local random ID (not Android ID or a guest game's identity).
- Rotate the panel's own HMAC key in Android Keystore (not auth/anti-cheat HMAC).
- Hide until next virtual-process start.

No `SYSTEM_ALERT_WINDOW` permission is needed. Controls are scoped to
virtual activities and detached during pause/destroy. The existing SDK
license and Google OAuth bridge remain unchanged.

This is an Android View-based overlay inspired by ImGui styling, not a Dear
ImGui native renderer. Test on your physical phone after installing the
signed APK, especially for fullscreen games using SurfaceView or Vulkan.
