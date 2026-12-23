# suitecrm_ticket_scanner

A new Flutter project.

## Getting Started

This project is a starting point for a Flutter application.

A few resources to get you started if this is your first Flutter project:

- [Lab: Write your first Flutter app](https://docs.flutter.dev/get-started/codelab)
- [Cookbook: Useful Flutter samples](https://docs.flutter.dev/cookbook)

For help getting started with Flutter development, view the
[online documentation](https://docs.flutter.dev/), which offers tutorials,
samples, guidance on mobile development, and a full API reference.

## Android release signing

Release builds require your own signing key; they no longer use the Android debug key.
If the app has already been published, use the existing upload/signing key required by
your app store rather than generating a new identity. Keep the keystore and passwords
private and back them up securely; losing the key can prevent future updates.

For a new app, create a keystore outside the repository. From PowerShell, run:

```powershell
keytool -genkeypair -v -keystore "$env:USERPROFILE\crmevent-upload.jks" -alias upload -keyalg RSA -keysize 2048 -validity 10000
```

Follow the prompts and record the keystore and key passwords securely. Create
`android\key.properties` locally with the following values, substituting your actual
path and passwords. In this Java properties file, double each Windows backslash:

```properties
storeFile=C:\\Users\\your-user\\crmevent-upload.jks
storePassword=your-keystore-password
keyAlias=upload
keyPassword=your-key-password
```

The properties file and keystores under `android` are ignored by Git. Do not commit
or share them; restrict local access to the properties file. From the Flutter app
directory, build the signed APK with:

```powershell
flutter build apk --release
```

For Google Play, use `flutter build appbundle --release` instead. Android build
outputs are configured under `%TEMP%\suitecrm_ticket_scanner_build\app\outputs`;
the Flutter APK is in its `flutter-apk\app-release.apk` subdirectory.
