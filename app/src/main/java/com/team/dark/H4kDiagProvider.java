package com.team.dark;

import android.content.ContentProvider;
import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.net.Uri;

import java.io.File;
import java.io.FileWriter;

public final class H4kDiagProvider extends ContentProvider {

    @Override
    public boolean onCreate() {
        try {
            Context ctx = getContext();
            if (ctx == null) return true;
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
            String line = "H4K-GATE proc=" + android.os.Process.myPid()
                    + " cmd=" + readCmdline()
                    + " p8=" + com.parallax.box.h4k.p8.ok(ctx)
                    + " a9=" + com.parallax.box.x6.a9(ctx)
                    + " a8=" + com.parallax.box.x6.a8(ctx)
                    + " connectAuth=" + com.parallax.box.h4k.r9.connectAuthorized()
                    + " strict=" + com.parallax.box.h4k.r9.isStrict(ctx)
                    + " cert=" + com.parallax.box.h4k.r9.c1(ctx)
                    + " n7=" + com.parallax.box.core.z1.n7()
                    + " nY=" + com.parallax.box.core.z1.nY()
                    + " n0=" + com.parallax.box.h4k.Q7.n0(com.parallax.box.h4k.U5.SEED)
                    + " pin=3f6ad1e4a3969e539b432976b8256e9a3fc07ff3a6f7c818642590be57941c"
                    + " xposed=" + xposed + "\n";
            try (FileWriter w = new FileWriter(new File(ctx.getFilesDir(), "h4k_gate_diag.txt"), true)) {
                w.write(line);
            }
        } catch (Throwable ignored) {
        }
        return true;
    }

    private static String readCmdline() {
        try {
            byte[] b = new byte[256];
            int n = new java.io.FileInputStream("/proc/self/cmdline").read(b);
            return n > 0 ? new String(b, 0, n).replace('\0', ' ') : "";
        } catch (Throwable t) {
            return "?";
        }
    }

    @Override public Cursor query(Uri uri, String[] p, String s, String[] a, String o) { return null; }
    @Override public String getType(Uri uri) { return null; }
    @Override public Uri insert(Uri uri, ContentValues v) { return null; }
    @Override public int delete(Uri uri, String s, String[] a) { return 0; }
    @Override public int update(Uri uri, ContentValues v, String s, String[] a) { return 0; }
}
