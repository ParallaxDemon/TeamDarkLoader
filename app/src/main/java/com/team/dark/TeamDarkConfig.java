package com.team.dark;

/**
 * Build-pinned configuration for the TeamDarkLoader + ParallaxBox release.
 */
public final class TeamDarkConfig {

    private TeamDarkConfig() {}

    /** ParallaxBox SDK license bound to this loader build. */
    public static final String SDK_KEY = "FB-A2VRU86BM3L7W4";

    /** Release signer bound into the SDK tamper pin and the owner panel. */
    public static final String RELEASE_CERT_SHA256 =
            "95D42274430C198E20056DA00E5E4DCAFD5935D93D2E4380E2788B1B7FF8A32F";

    public static final String TARGET_PACKAGE = "com.pubg.imobile";

    public static final boolean ENABLE_DAEMON_SERVICE = false;
}
