# Keep ML Kit, Barhopper, CameraX, and mobile_scanner classes intact if R8 is enabled later.
-keep class com.google.mlkit.** { *; }
-keep class com.google.android.libraries.barhopper.** { *; }
-keep class com.google.android.gms.internal.mlkit_vision_barcode_bundled.** { *; }
-keep class com.google.firebase.components.** { *; }
-keep class dev.steenbakker.mobile_scanner.** { *; }
-keep class androidx.camera.** { *; }
-keep class gh.ucotrace.uco_collector.** { *; }
