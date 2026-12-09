package com.team.dark;

import android.app.Application;
import android.content.Context;
import android.util.Log;
import androidx.annotation.Keep;

import com.team.dark.utils.TeamDark5;
import com.team.dark.utils.TeamDark6;

import net_62v.external.MetaActivationManager;

import org.lsposed.lsparanoid.Obfuscate;

import java.io.File;
import java.io.FileInputStream;
import java.util.concurrent.atomic.AtomicBoolean;

import com.parallax.box.ParallaxBoxCore;
import com.parallax.box.app.configuration.AppLifecycleCallback;

@Obfuscate
public class TeamDark1 extends Application {

    static {
        try {
            System.loadLibrary("TeamDarkLoader");
        } catch (Throwable ignored) {
            // Login activity performs a fail-closed native readiness check.
        }
    }

    public static native String getSdkKey();

    private static final String TAG = "TeamDark1";
    private static final String PKG_BGMI = "com.pubg.imobile";
    private static final AtomicBoolean CALLBACK_REGISTERED = new AtomicBoolean(false);
    private static final AtomicBoolean SERVER_LOADER_LOADING = new AtomicBoolean(false);
    private static final AtomicBoolean SERVER_LOADER_LOADED = new AtomicBoolean(false);

    @Override
    protected void attachBaseContext(Context base) {
        super.attachBaseContext(base);
        try {
            ParallaxBoxCore.setEnableDaemonService(TeamDarkConfig.ENABLE_DAEMON_SERVICE);
            ParallaxBoxCore.get().doAttachBaseContext(base);
            registerServerLoaderCallback(base.getApplicationContext());
        } catch (Exception e) {
            e.printStackTrace();
        }
    }

    private static void registerServerLoaderCallback(Context hostContext) {
        if (hostContext == null || !CALLBACK_REGISTERED.compareAndSet(false, true)) {
            return;
        }

        ParallaxBoxCore.get().addAppLifecycleCallback(new AppLifecycleCallback() {
            @Override
            public void beforeApplicationOnCreate(
                    String packageName,
                    String processName,
                    Application application,
                    int userId) {
                loadTrustedServerLoader(hostContext, packageName, processName, "beforeApplicationOnCreate");
            }

            @Override
            public void afterApplicationOnCreate(
                    String packageName,
                    String processName,
                    Application application,
                    int userId) {
                loadTrustedServerLoader(hostContext, packageName, processName, "afterApplicationOnCreate");
            }
        });
    }

    /**
     * Called by the SDK only when the signed native authorization is valid
     * and the target virtual guest is the BGMI main process. Android's real
     * package and signing identity are never modified.
     */
    @Keep
    public static boolean loadVerifiedSecurityModuleForSdk(
            Context hostContext, String packageName, String processName) {
        loadTrustedServerLoader(hostContext, packageName, processName, "SDK guest bind");
        return SERVER_LOADER_LOADED.get();
    }

    private static void loadTrustedServerLoader(
            Context hostContext,
            String packageName,
            String processName,
            String stage) {
        if (!isBgmiMainProcess(packageName, processName) || SERVER_LOADER_LOADED.get()) return;
        // Caller-supplied strings never establish the actual virtual process.
        if (!ParallaxBoxCore.get().isParallaxProcess()
                || !PKG_BGMI.equals(packageName)
                || (processName != null && !processName.isEmpty()
                    && !PKG_BGMI.equals(processName))) {
            Log.w(TAG, "Trusted module denied outside the actual BGMI guest main process");
            return;
        }
        if (!SERVER_LOADER_LOADING.compareAndSet(false, true)) return;
        try {
            if (hostContext == null || !"com.team.dark".equals(hostContext.getPackageName())
                    || !MetaActivationManager.getActivatedStatus()) {
                Log.w(TAG, "Trusted module denied: host identity or signed SDK grant invalid");
                return;
            }

            File loader = TeamDark5.trustedLoaderFile(hostContext);
            File root = new File(hostContext.getFilesDir(), "loader");
            if (!loader.getCanonicalPath().equals(
                        new File(root, TeamDark5.TRUSTED_LOADER_NAME).getCanonicalPath())
                    || !loader.getCanonicalPath().startsWith(
                        root.getCanonicalPath() + File.separator)
                    || !isUsableSharedObject(loader)) {
                Log.e(TAG, "Trusted module missing, wrong ABI, or invalid ELF at " + stage);
                return;
            }

            TeamDark6 secure = new TeamDark6(hostContext);
            String hash = secure.getSt(TeamDark5.LOADER_HASH_KEY, "");
            String sizeText = secure.getSt(TeamDark5.LOADER_SIZE_KEY, "");
            long boundSize = Long.parseLong(sizeText);
            if (!hash.matches("(?i)[a-f0-9]{64}") || boundSize <= 0L
                    || loader.length() != boundSize
                    || !TeamDark2.nativeVerifyServerLoader(hostContext, hash, boundSize)) {
                Log.e(TAG, "Trusted module fingerprint or native verification failed at " + stage);
                return;
            }

            // Fail closed on expired/revoked signed capability before dlopen.
            if (!MetaActivationManager.getActivatedStatus()) return;
            hardenLoaderPermissions(loader);
            System.load(loader.getCanonicalPath());
            SERVER_LOADER_LOADED.set(true);
            Log.i(TAG, "Verified module loaded in virtual BGMI main process at " + stage);
        } catch (UnsatisfiedLinkError error) {
            Log.e(TAG, "Trusted module dlopen failed at " + stage, error);
        } catch (Throwable throwable) {
            Log.e(TAG, "Trusted module verification/load failed at " + stage, throwable);
        } finally {
            SERVER_LOADER_LOADING.set(false);
        }
    }

    private static boolean isBgmiMainProcess(String packageName, String processName) {
        return PKG_BGMI.equals(packageName)
                && (processName == null || processName.length() == 0 || PKG_BGMI.equals(processName));
    }

    private static boolean isUsableSharedObject(File file) {
        if (file == null || !file.isFile() || file.length() < 16L) {
            return false;
        }

        try (FileInputStream input = new FileInputStream(file)) {
            if (input.read() != 0x7f || input.read() != 'E'
                    || input.read() != 'L' || input.read() != 'F') return false;
            int abiClass = input.read();
            return abiClass == (android.os.Process.is64Bit() ? 2 : 1);
        } catch (Throwable ignored) {
            return false;
        }
    }

    private static void hardenLoaderPermissions(File loader) {
        try {
            loader.setReadable(true, true);
            loader.setWritable(false, false);
            loader.setExecutable(true, true);
        } catch (Throwable ignored) {
            // Best-effort chmod; System.load will report the real failure if permissions are bad.
        }
    }

    @Override
    public void onCreate() {
        super.onCreate();
        ParallaxBoxCore.get().doCreate();
        activateSdkInBackground();
    }

    /**
     * Activation is a panel call. Do it off the main thread and only bind the
     * loader login gate once the panel has returned a live lease.
     */
    private void activateSdkInBackground() {
        new Thread(() -> {
            try {
                logSdkGates();
                boolean activated = com.parallax.box.core.system.api.MetaActivationManager
                        .activateSdkAndWait(TeamDarkConfig.SDK_KEY, 30_000L);
                Log.i(TAG, "ParallaxBox activation=" + activated
                        + " message=" + MetaActivationManager.getServerMessage());
                if (activated) {
                    boolean gate = com.parallax.box.x6.a5(getApplicationContext(), TeamDarkConfig.SDK_KEY);
                    try (java.io.FileWriter w = new java.io.FileWriter(
                            new java.io.File(getFilesDir(), "sdk_gate_diag.txt"), true)) {
                        w.write("a5=" + gate + "\n");
                    } catch (Throwable ignored) {
                    }
                }
            } catch (Throwable throwable) {
                Log.e(TAG, "ParallaxBox activation failed", throwable);
            }
        }, "teamdark-activation").start();
    }

    private void logSdkGates() {
        try {
            boolean xposed = false;
            for (String name : new String[]{
                    "de.robv.android.xposed.XposedBridge",
                    "de.robv.android.xposed.XposedHelpers",
                    "org.lsposed.lspd.core.LSPosedCore"}) {
                try {
                    Class.forName(name);
                    xposed = true;
                } catch (Throwable ignored) {
                }
            }
            String line = "SDK-GATE p8=" + com.parallax.box.h4k.p8.ok(getApplicationContext())
                    + " a3=" + com.parallax.box.h4k.r9.a3(getApplicationContext())
                    + " cert=" + com.parallax.box.h4k.r9.c1(getApplicationContext())
                    + " n7=" + com.parallax.box.core.z1.n7()
                    + " nY=" + com.parallax.box.core.z1.nY()
                    + " dbg=" + android.os.Debug.isDebuggerConnected()
                    + " xposed=" + xposed + "\n";
            try (java.io.FileWriter w = new java.io.FileWriter(
                    new java.io.File(getFilesDir(), "sdk_gate_diag.txt"), true)) {
                w.write(line);
            }
        } catch (Throwable throwable) {
            try (java.io.FileWriter w = new java.io.FileWriter(
                    new java.io.File(getFilesDir(), "sdk_gate_diag.txt"), true)) {
                w.write("SDK-GATE probe failed: " + throwable + "\n");
            } catch (Throwable ignored) {
            }
        }
    }
}
