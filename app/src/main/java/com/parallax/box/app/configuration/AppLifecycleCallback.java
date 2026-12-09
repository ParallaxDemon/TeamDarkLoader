package com.parallax.box.app.configuration;

import android.app.Application;

import f.b.q;

/**
 * Stable loader-side callback surface for the fresh ParallaxBox AAR.
 * The AAR exposes its guest lifecycle hook as the obfuscated f.b.q base;
 * this class keeps TeamDark source independent of that symbol.
 */
public abstract class AppLifecycleCallback extends q {

    @Override
    public void beforeApplicationOnCreate(String packageName, String processName,
                                          Application application, int userId) {
    }

    @Override
    public void afterApplicationOnCreate(String packageName, String processName,
                                         Application application, int userId) {
    }
}
