import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:intl/intl.dart' as intl;

import 'app_localizations_ru.dart';
import 'app_localizations_uz.dart';

// ignore_for_file: type=lint

/// Callers can lookup localized strings with an instance of AppLocalizations
/// returned by `AppLocalizations.of(context)`.
///
/// Applications need to include `AppLocalizations.delegate()` in their app's
/// `localizationDelegates` list, and the locales they support in the app's
/// `supportedLocales` list. For example:
///
/// ```dart
/// import 'l10n/app_localizations.dart';
///
/// return MaterialApp(
///   localizationsDelegates: AppLocalizations.localizationsDelegates,
///   supportedLocales: AppLocalizations.supportedLocales,
///   home: MyApplicationHome(),
/// );
/// ```
///
/// ## Update pubspec.yaml
///
/// Please make sure to update your pubspec.yaml to include the following
/// packages:
///
/// ```yaml
/// dependencies:
///   # Internationalization support.
///   flutter_localizations:
///     sdk: flutter
///   intl: any # Use the pinned version from flutter_localizations
///
///   # Rest of dependencies
/// ```
///
/// ## iOS Applications
///
/// iOS applications define key application metadata, including supported
/// locales, in an Info.plist file that is built into the application bundle.
/// To configure the locales supported by your app, you’ll need to edit this
/// file.
///
/// First, open your project’s ios/Runner.xcworkspace Xcode workspace file.
/// Then, in the Project Navigator, open the Info.plist file under the Runner
/// project’s Runner folder.
///
/// Next, select the Information Property List item, select Add Item from the
/// Editor menu, then select Localizations from the pop-up menu.
///
/// Select and expand the newly-created Localizations item then, for each
/// locale your application supports, add a new item and select the locale
/// you wish to add from the pop-up menu in the Value field. This list should
/// be consistent with the languages listed in the AppLocalizations.supportedLocales
/// property.
abstract class AppLocalizations {
  AppLocalizations(String locale) : localeName = intl.Intl.canonicalizedLocale(locale.toString());

  final String localeName;

  static AppLocalizations of(BuildContext context) {
    return Localizations.of<AppLocalizations>(context, AppLocalizations)!;
  }

  static const LocalizationsDelegate<AppLocalizations> delegate = _AppLocalizationsDelegate();

  /// A list of this localizations delegate along with the default localizations
  /// delegates.
  ///
  /// Returns a list of localizations delegates containing this delegate along with
  /// GlobalMaterialLocalizations.delegate, GlobalCupertinoLocalizations.delegate,
  /// and GlobalWidgetsLocalizations.delegate.
  ///
  /// Additional delegates can be added by appending to this list in
  /// MaterialApp. This list does not have to be used at all if a custom list
  /// of delegates is preferred or required.
  static const List<LocalizationsDelegate<dynamic>> localizationsDelegates = <LocalizationsDelegate<dynamic>>[
    delegate,
    GlobalMaterialLocalizations.delegate,
    GlobalCupertinoLocalizations.delegate,
    GlobalWidgetsLocalizations.delegate,
  ];

  /// A list of this localizations delegate's supported locales.
  static const List<Locale> supportedLocales = <Locale>[Locale('ru'), Locale('uz')];

  /// No description provided for @appName.
  ///
  /// In uz, this message translates to:
  /// **'GilamGo'**
  String get appName;

  /// No description provided for @devBadge.
  ///
  /// In uz, this message translates to:
  /// **'DEV'**
  String get devBadge;

  /// No description provided for @retry.
  ///
  /// In uz, this message translates to:
  /// **'Qayta urinib koʻrish'**
  String get retry;

  /// No description provided for @cancel.
  ///
  /// In uz, this message translates to:
  /// **'Bekor qilish'**
  String get cancel;

  /// No description provided for @save.
  ///
  /// In uz, this message translates to:
  /// **'Saqlash'**
  String get save;

  /// No description provided for @close.
  ///
  /// In uz, this message translates to:
  /// **'Yopish'**
  String get close;

  /// No description provided for @continueAction.
  ///
  /// In uz, this message translates to:
  /// **'Davom etish'**
  String get continueAction;

  /// No description provided for @back.
  ///
  /// In uz, this message translates to:
  /// **'Orqaga'**
  String get back;

  /// No description provided for @done.
  ///
  /// In uz, this message translates to:
  /// **'Tayyor'**
  String get done;

  /// No description provided for @edit.
  ///
  /// In uz, this message translates to:
  /// **'Tahrirlash'**
  String get edit;

  /// No description provided for @delete.
  ///
  /// In uz, this message translates to:
  /// **'Oʻchirish'**
  String get delete;

  /// No description provided for @yes.
  ///
  /// In uz, this message translates to:
  /// **'Ha'**
  String get yes;

  /// No description provided for @no.
  ///
  /// In uz, this message translates to:
  /// **'Yoʻq'**
  String get no;

  /// No description provided for @seeAll.
  ///
  /// In uz, this message translates to:
  /// **'Barchasi'**
  String get seeAll;

  /// No description provided for @requiredField.
  ///
  /// In uz, this message translates to:
  /// **'Toʻldirish shart.'**
  String get requiredField;

  /// No description provided for @money.
  ///
  /// In uz, this message translates to:
  /// **'{amount} soʻm'**
  String money(String amount);

  /// No description provided for @perSqm.
  ///
  /// In uz, this message translates to:
  /// **'{price} / m²'**
  String perSqm(String price);

  /// No description provided for @perPiece.
  ///
  /// In uz, this message translates to:
  /// **'{price} / dona'**
  String perPiece(String price);

  /// No description provided for @unitSqm.
  ///
  /// In uz, this message translates to:
  /// **'m²'**
  String get unitSqm;

  /// No description provided for @unitPiece.
  ///
  /// In uz, this message translates to:
  /// **'dona'**
  String get unitPiece;

  /// No description provided for @unitMetre.
  ///
  /// In uz, this message translates to:
  /// **'m'**
  String get unitMetre;

  /// No description provided for @lineFormula.
  ///
  /// In uz, this message translates to:
  /// **'{quantity} {unit} × {price}'**
  String lineFormula(String quantity, String unit, String price);

  /// No description provided for @errorNetwork.
  ///
  /// In uz, this message translates to:
  /// **'Internet aloqasi mavjud emas.'**
  String get errorNetwork;

  /// No description provided for @errorTimeout.
  ///
  /// In uz, this message translates to:
  /// **'Server javob bermadi. Qayta urinib koʻring.'**
  String get errorTimeout;

  /// No description provided for @errorServer.
  ///
  /// In uz, this message translates to:
  /// **'Serverda xatolik. Keyinroq urinib koʻring.'**
  String get errorServer;

  /// No description provided for @errorForbidden.
  ///
  /// In uz, this message translates to:
  /// **'Bu amalga ruxsat yoʻq.'**
  String get errorForbidden;

  /// No description provided for @errorNotFound.
  ///
  /// In uz, this message translates to:
  /// **'Maʼlumot topilmadi.'**
  String get errorNotFound;

  /// No description provided for @errorValidation.
  ///
  /// In uz, this message translates to:
  /// **'Maʼlumotlarni tekshiring.'**
  String get errorValidation;

  /// No description provided for @errorRateLimited.
  ///
  /// In uz, this message translates to:
  /// **'Juda koʻp urinish. Biroz kuting.'**
  String get errorRateLimited;

  /// No description provided for @errorRule.
  ///
  /// In uz, this message translates to:
  /// **'Amalni bajarib boʻlmadi.'**
  String get errorRule;

  /// No description provided for @errorUnknown.
  ///
  /// In uz, this message translates to:
  /// **'Nimadir xato ketdi.'**
  String get errorUnknown;

  /// No description provided for @errorFactoryUnavailable.
  ///
  /// In uz, this message translates to:
  /// **'Ushbu xizmat hozircha buyurtma qabul qilmayapti.'**
  String get errorFactoryUnavailable;

  /// No description provided for @errorCustomerBlocked.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma berish hozircha mavjud emas.'**
  String get errorCustomerBlocked;

  /// No description provided for @errorDetail.
  ///
  /// In uz, this message translates to:
  /// **'Tafsilot: {detail}'**
  String errorDetail(String detail);

  /// No description provided for @sessionExpired.
  ///
  /// In uz, this message translates to:
  /// **'Sessiya tugadi. Qaytadan kiring.'**
  String get sessionExpired;

  /// No description provided for @accountSuspended.
  ///
  /// In uz, this message translates to:
  /// **'Hisobingiz bloklangan.'**
  String get accountSuspended;

  /// No description provided for @accountForAdminPanel.
  ///
  /// In uz, this message translates to:
  /// **'Bu hisob administrator paneli uchun. Ilovaga mijoz hisobingiz bilan kiring.'**
  String get accountForAdminPanel;

  /// No description provided for @accountForOrganizationApp.
  ///
  /// In uz, this message translates to:
  /// **'Bu hisob korxona ilovasi uchun. Ilovaga mijoz hisobingiz bilan kiring.'**
  String get accountForOrganizationApp;

  /// No description provided for @offlineBanner.
  ///
  /// In uz, this message translates to:
  /// **'Internet yoʻq — maʼlumotlar yangilanmagan boʻlishi mumkin.'**
  String get offlineBanner;

  /// No description provided for @offlineAction.
  ///
  /// In uz, this message translates to:
  /// **'Bu amal uchun internet kerak.'**
  String get offlineAction;

  /// No description provided for @configErrorTitle.
  ///
  /// In uz, this message translates to:
  /// **'Ilova notoʻgʻri sozlangan'**
  String get configErrorTitle;

  /// No description provided for @welcomeTitle.
  ///
  /// In uz, this message translates to:
  /// **'Gilamlaringizni tozalashning qulay usuli'**
  String get welcomeTitle;

  /// No description provided for @welcomeSubtitle.
  ///
  /// In uz, this message translates to:
  /// **'Yaqin atrofdagi gilam yuvish xizmatlarini toping, narxni oldindan biling va buyurtmani kuzatib boring.'**
  String get welcomeSubtitle;

  /// No description provided for @signIn.
  ///
  /// In uz, this message translates to:
  /// **'Kirish'**
  String get signIn;

  /// No description provided for @phone.
  ///
  /// In uz, this message translates to:
  /// **'Telefon raqam'**
  String get phone;

  /// No description provided for @email.
  ///
  /// In uz, this message translates to:
  /// **'E-mail'**
  String get email;

  /// No description provided for @emailOptional.
  ///
  /// In uz, this message translates to:
  /// **'E-mail (ixtiyoriy)'**
  String get emailOptional;

  /// No description provided for @password.
  ///
  /// In uz, this message translates to:
  /// **'Parol'**
  String get password;

  /// No description provided for @passwordConfirm.
  ///
  /// In uz, this message translates to:
  /// **'Parolni takrorlang'**
  String get passwordConfirm;

  /// No description provided for @name.
  ///
  /// In uz, this message translates to:
  /// **'Ism'**
  String get name;

  /// No description provided for @loginWithEmail.
  ///
  /// In uz, this message translates to:
  /// **'E-mail bilan kirish'**
  String get loginWithEmail;

  /// No description provided for @loginWithPhone.
  ///
  /// In uz, this message translates to:
  /// **'Telefon raqam bilan kirish'**
  String get loginWithPhone;

  /// No description provided for @phoneHint.
  ///
  /// In uz, this message translates to:
  /// **'XX XXX XX XX'**
  String get phoneHint;

  /// No description provided for @unreadLabel.
  ///
  /// In uz, this message translates to:
  /// **'Yangi'**
  String get unreadLabel;

  /// No description provided for @phoneInvalid.
  ///
  /// In uz, this message translates to:
  /// **'Raqamni toʻliq kiriting: +998 XX XXX XX XX'**
  String get phoneInvalid;

  /// No description provided for @passwordRules.
  ///
  /// In uz, this message translates to:
  /// **'Kamida 8 ta belgi, harf va raqam.'**
  String get passwordRules;

  /// No description provided for @passwordsDontMatch.
  ///
  /// In uz, this message translates to:
  /// **'Parollar mos emas.'**
  String get passwordsDontMatch;

  /// No description provided for @nameRequired.
  ///
  /// In uz, this message translates to:
  /// **'Ismingizni kiriting.'**
  String get nameRequired;

  /// No description provided for @orDivider.
  ///
  /// In uz, this message translates to:
  /// **'yoki'**
  String get orDivider;

  /// No description provided for @telegramSignIn.
  ///
  /// In uz, this message translates to:
  /// **'Telegram orqali kirish'**
  String get telegramSignIn;

  /// No description provided for @telegramStepStart.
  ///
  /// In uz, this message translates to:
  /// **'Botda “Start”ni bosing'**
  String get telegramStepStart;

  /// No description provided for @telegramStepStartHint.
  ///
  /// In uz, this message translates to:
  /// **'Quyidagi tugma GilamGo botini ochadi'**
  String get telegramStepStartHint;

  /// No description provided for @telegramStepPhone.
  ///
  /// In uz, this message translates to:
  /// **'Raqamingizni yuboring'**
  String get telegramStepPhone;

  /// No description provided for @telegramStepPhoneHint.
  ///
  /// In uz, this message translates to:
  /// **'Bot “Raqamni yuborish” tugmasini koʻrsatadi'**
  String get telegramStepPhoneHint;

  /// No description provided for @telegramStepCode.
  ///
  /// In uz, this message translates to:
  /// **'Kodni nusxalab, ilovaga qayting'**
  String get telegramStepCode;

  /// No description provided for @telegramStepCodeHint.
  ///
  /// In uz, this message translates to:
  /// **'6 xonali kod darhol keladi'**
  String get telegramStepCodeHint;

  /// No description provided for @telegramOpen.
  ///
  /// In uz, this message translates to:
  /// **'Telegramni ochish'**
  String get telegramOpen;

  /// No description provided for @telegramOpenAgain.
  ///
  /// In uz, this message translates to:
  /// **'Telegramni qayta ochish'**
  String get telegramOpenAgain;

  /// No description provided for @telegramCodeTitle.
  ///
  /// In uz, this message translates to:
  /// **'Kodni kiriting'**
  String get telegramCodeTitle;

  /// No description provided for @telegramCodeHint.
  ///
  /// In uz, this message translates to:
  /// **'GilamGo boti yuborgan 6 xonali kodni kiriting.'**
  String get telegramCodeHint;

  /// No description provided for @telegramConfirm.
  ///
  /// In uz, this message translates to:
  /// **'Tasdiqlash'**
  String get telegramConfirm;

  /// No description provided for @telegramPasteCode.
  ///
  /// In uz, this message translates to:
  /// **'Nusxalangan kodni qoʻyish'**
  String get telegramPasteCode;

  /// No description provided for @telegramNoCodeCopied.
  ///
  /// In uz, this message translates to:
  /// **'6 xonali kod nusxalanmagan. Botda “Kodni nusxalash”ni bosing.'**
  String get telegramNoCodeCopied;

  /// No description provided for @telegramCodeWrong.
  ///
  /// In uz, this message translates to:
  /// **'Kod notoʻgʻri yoki eskirgan. Tekshirib, qayta kiriting.'**
  String get telegramCodeWrong;

  /// No description provided for @telegramNoCode.
  ///
  /// In uz, this message translates to:
  /// **'Kod kelmadimi? Botda “Start”ni qayta bosing.'**
  String get telegramNoCode;

  /// No description provided for @telegramNotOpened.
  ///
  /// In uz, this message translates to:
  /// **'Telegram ochilmadi. U telefoningizda oʻrnatilganini tekshiring.'**
  String get telegramNotOpened;

  /// No description provided for @telegramExpired.
  ///
  /// In uz, this message translates to:
  /// **'Kirish vaqti tugadi. Telegramni ochib, qaytadan boshlang.'**
  String get telegramExpired;

  /// No description provided for @telegramUnavailable.
  ///
  /// In uz, this message translates to:
  /// **'Telegram orqali kirish hozircha ishlamayapti. SMS kod bilan kiring.'**
  String get telegramUnavailable;

  /// No description provided for @navHome.
  ///
  /// In uz, this message translates to:
  /// **'Bosh sahifa'**
  String get navHome;

  /// No description provided for @navFactories.
  ///
  /// In uz, this message translates to:
  /// **'Korxonalar'**
  String get navFactories;

  /// No description provided for @navOrders.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmalar'**
  String get navOrders;

  /// No description provided for @navNotifications.
  ///
  /// In uz, this message translates to:
  /// **'Bildirishnomalar'**
  String get navNotifications;

  /// No description provided for @navNotificationsTab.
  ///
  /// In uz, this message translates to:
  /// **'Xabarlar'**
  String get navNotificationsTab;

  /// No description provided for @closeWizard.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmani yopish'**
  String get closeWizard;

  /// No description provided for @navProfile.
  ///
  /// In uz, this message translates to:
  /// **'Profil'**
  String get navProfile;

  /// No description provided for @homeGreeting.
  ///
  /// In uz, this message translates to:
  /// **'Salom, {name}'**
  String homeGreeting(String name);

  /// No description provided for @homeHeadline.
  ///
  /// In uz, this message translates to:
  /// **'Gilamlaringizni tozalashning qulay usuli'**
  String get homeHeadline;

  /// No description provided for @placeOrder.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma berish'**
  String get placeOrder;

  /// No description provided for @nearbyServices.
  ///
  /// In uz, this message translates to:
  /// **'Yaqin atrofdagi korxonalar'**
  String get nearbyServices;

  /// No description provided for @popularServices.
  ///
  /// In uz, this message translates to:
  /// **'Korxonalar'**
  String get popularServices;

  /// No description provided for @activeOrder.
  ///
  /// In uz, this message translates to:
  /// **'Faol buyurtma'**
  String get activeOrder;

  /// No description provided for @viewOrder.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmani koʻrish'**
  String get viewOrder;

  /// No description provided for @recentOrders.
  ///
  /// In uz, this message translates to:
  /// **'Soʻnggi buyurtmalar'**
  String get recentOrders;

  /// No description provided for @noOrdersYet.
  ///
  /// In uz, this message translates to:
  /// **'Hali buyurtmalar yoʻq'**
  String get noOrdersYet;

  /// No description provided for @noOrdersHint.
  ///
  /// In uz, this message translates to:
  /// **'Birinchi buyurtmangizni bering — gilamlaringizni oʻzimiz olib ketamiz.'**
  String get noOrdersHint;

  /// No description provided for @searchFactories.
  ///
  /// In uz, this message translates to:
  /// **'Nomi, shahar yoki tuman'**
  String get searchFactories;

  /// No description provided for @nearby.
  ///
  /// In uz, this message translates to:
  /// **'Yaqin atrofda'**
  String get nearby;

  /// No description provided for @allFactories.
  ///
  /// In uz, this message translates to:
  /// **'Barcha korxonalar'**
  String get allFactories;

  /// No description provided for @listView.
  ///
  /// In uz, this message translates to:
  /// **'Roʻyxat'**
  String get listView;

  /// No description provided for @mapView.
  ///
  /// In uz, this message translates to:
  /// **'Xarita'**
  String get mapView;

  /// No description provided for @useMyLocation.
  ///
  /// In uz, this message translates to:
  /// **'Joylashuvimni aniqlash'**
  String get useMyLocation;

  /// No description provided for @locationDenied.
  ///
  /// In uz, this message translates to:
  /// **'Joylashuvga ruxsat berilmadi. Roʻyxatdan tanlang.'**
  String get locationDenied;

  /// No description provided for @locationUnavailable.
  ///
  /// In uz, this message translates to:
  /// **'Joylashuvni aniqlab boʻlmadi.'**
  String get locationUnavailable;

  /// No description provided for @noFactories.
  ///
  /// In uz, this message translates to:
  /// **'Hech narsa topilmadi'**
  String get noFactories;

  /// No description provided for @noFactoriesHint.
  ///
  /// In uz, this message translates to:
  /// **'Boshqa soʻz bilan qidirib koʻring.'**
  String get noFactoriesHint;

  /// No description provided for @noNearbyFactories.
  ///
  /// In uz, this message translates to:
  /// **'Yaqin atrofda xizmat topilmadi.'**
  String get noNearbyFactories;

  /// No description provided for @openNow.
  ///
  /// In uz, this message translates to:
  /// **'Hozir ochiq'**
  String get openNow;

  /// No description provided for @closedNow.
  ///
  /// In uz, this message translates to:
  /// **'Hozir yopiq'**
  String get closedNow;

  /// No description provided for @hoursUnknown.
  ///
  /// In uz, this message translates to:
  /// **'Ish vaqti koʻrsatilmagan'**
  String get hoursUnknown;

  /// No description provided for @distanceKm.
  ///
  /// In uz, this message translates to:
  /// **'{km} km'**
  String distanceKm(String km);

  /// No description provided for @pickupAvailable.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketish'**
  String get pickupAvailable;

  /// No description provided for @deliveryAvailable.
  ///
  /// In uz, this message translates to:
  /// **'Yetkazib berish'**
  String get deliveryAvailable;

  /// No description provided for @minimumOrder.
  ///
  /// In uz, this message translates to:
  /// **'Minimal buyurtma: {amount}'**
  String minimumOrder(String amount);

  /// No description provided for @notAcceptingOrders.
  ///
  /// In uz, this message translates to:
  /// **'Hozircha buyurtma qabul qilmayapti'**
  String get notAcceptingOrders;

  /// No description provided for @services.
  ///
  /// In uz, this message translates to:
  /// **'Xizmatlar va narxlar'**
  String get services;

  /// No description provided for @workingHours.
  ///
  /// In uz, this message translates to:
  /// **'Ish vaqti'**
  String get workingHours;

  /// No description provided for @contacts.
  ///
  /// In uz, this message translates to:
  /// **'Aloqa'**
  String get contacts;

  /// No description provided for @call.
  ///
  /// In uz, this message translates to:
  /// **'Qoʻngʻiroq qilish'**
  String get call;

  /// No description provided for @dayOff.
  ///
  /// In uz, this message translates to:
  /// **'Dam olish kuni'**
  String get dayOff;

  /// No description provided for @weekday1.
  ///
  /// In uz, this message translates to:
  /// **'Dushanba'**
  String get weekday1;

  /// No description provided for @weekday2.
  ///
  /// In uz, this message translates to:
  /// **'Seshanba'**
  String get weekday2;

  /// No description provided for @weekday3.
  ///
  /// In uz, this message translates to:
  /// **'Chorshanba'**
  String get weekday3;

  /// No description provided for @weekday4.
  ///
  /// In uz, this message translates to:
  /// **'Payshanba'**
  String get weekday4;

  /// No description provided for @weekday5.
  ///
  /// In uz, this message translates to:
  /// **'Juma'**
  String get weekday5;

  /// No description provided for @weekday6.
  ///
  /// In uz, this message translates to:
  /// **'Shanba'**
  String get weekday6;

  /// No description provided for @weekday7.
  ///
  /// In uz, this message translates to:
  /// **'Yakshanba'**
  String get weekday7;

  /// No description provided for @servicesMain.
  ///
  /// In uz, this message translates to:
  /// **'Tozalash'**
  String get servicesMain;

  /// No description provided for @servicesExtra.
  ///
  /// In uz, this message translates to:
  /// **'Qoʻshimcha xizmatlar'**
  String get servicesExtra;

  /// No description provided for @servicesDelivery.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketish va yetkazib berish'**
  String get servicesDelivery;

  /// No description provided for @fulfilmentOffered.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketish va yetkazib berish'**
  String get fulfilmentOffered;

  /// No description provided for @noServices.
  ///
  /// In uz, this message translates to:
  /// **'Xizmatlar hali qoʻshilmagan.'**
  String get noServices;

  /// No description provided for @statusPending.
  ///
  /// In uz, this message translates to:
  /// **'Kutilmoqda'**
  String get statusPending;

  /// No description provided for @statusAccepted.
  ///
  /// In uz, this message translates to:
  /// **'Tasdiqlandi'**
  String get statusAccepted;

  /// No description provided for @statusRejected.
  ///
  /// In uz, this message translates to:
  /// **'Rad etildi'**
  String get statusRejected;

  /// No description provided for @statusPickup.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketilmoqda'**
  String get statusPickup;

  /// No description provided for @statusReceived.
  ///
  /// In uz, this message translates to:
  /// **'Korxonada'**
  String get statusReceived;

  /// No description provided for @statusMeasuring.
  ///
  /// In uz, this message translates to:
  /// **'Oʻlchanmoqda'**
  String get statusMeasuring;

  /// No description provided for @statusWashing.
  ///
  /// In uz, this message translates to:
  /// **'Yuvilmoqda'**
  String get statusWashing;

  /// No description provided for @statusDrying.
  ///
  /// In uz, this message translates to:
  /// **'Quritilmoqda'**
  String get statusDrying;

  /// No description provided for @statusReady.
  ///
  /// In uz, this message translates to:
  /// **'Tayyor'**
  String get statusReady;

  /// No description provided for @statusDelivering.
  ///
  /// In uz, this message translates to:
  /// **'Yetkazilmoqda'**
  String get statusDelivering;

  /// No description provided for @statusCompleted.
  ///
  /// In uz, this message translates to:
  /// **'Yakunlandi'**
  String get statusCompleted;

  /// No description provided for @statusCancelled.
  ///
  /// In uz, this message translates to:
  /// **'Bekor qilindi'**
  String get statusCancelled;

  /// No description provided for @statusUnknown.
  ///
  /// In uz, this message translates to:
  /// **'Holat yangilandi'**
  String get statusUnknown;

  /// No description provided for @awaitingConfirmation.
  ///
  /// In uz, this message translates to:
  /// **'Narx tasdiqlanishi kutilmoqda'**
  String get awaitingConfirmation;

  /// No description provided for @priceConfirmed.
  ///
  /// In uz, this message translates to:
  /// **'Narx tasdiqlandi'**
  String get priceConfirmed;

  /// No description provided for @finalPriced.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx aniqlandi'**
  String get finalPriced;

  /// No description provided for @paymentUnpaid.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlanmagan'**
  String get paymentUnpaid;

  /// No description provided for @paymentPartial.
  ///
  /// In uz, this message translates to:
  /// **'Qisman toʻlangan'**
  String get paymentPartial;

  /// No description provided for @paymentPaid.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlangan'**
  String get paymentPaid;

  /// No description provided for @paymentOverpaid.
  ///
  /// In uz, this message translates to:
  /// **'Ortiqcha toʻlangan'**
  String get paymentOverpaid;

  /// No description provided for @paymentTitle.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov'**
  String get paymentTitle;

  /// No description provided for @payableTotal.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov summasi'**
  String get payableTotal;

  /// No description provided for @paidAmount.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlangan'**
  String get paidAmount;

  /// No description provided for @remainingAmount.
  ///
  /// In uz, this message translates to:
  /// **'Qolgan'**
  String get remainingAmount;

  /// No description provided for @creditAmount.
  ///
  /// In uz, this message translates to:
  /// **'Sizga qaytariladi'**
  String get creditAmount;

  /// No description provided for @paymentNote.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov korxonaning oʻzida qabul qilinadi (naqd yoki karta).'**
  String get paymentNote;

  /// No description provided for @ordersActive.
  ///
  /// In uz, this message translates to:
  /// **'Faol'**
  String get ordersActive;

  /// No description provided for @ordersHistory.
  ///
  /// In uz, this message translates to:
  /// **'Tarix'**
  String get ordersHistory;

  /// No description provided for @noActiveOrders.
  ///
  /// In uz, this message translates to:
  /// **'Faol buyurtmalar yoʻq'**
  String get noActiveOrders;

  /// No description provided for @noClosedOrders.
  ///
  /// In uz, this message translates to:
  /// **'Yakunlangan buyurtmalar yoʻq'**
  String get noClosedOrders;

  /// No description provided for @orderTitle.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma {number}'**
  String orderTitle(String number);

  /// No description provided for @timeline.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma holati'**
  String get timeline;

  /// No description provided for @orderItems.
  ///
  /// In uz, this message translates to:
  /// **'Xizmatlar'**
  String get orderItems;

  /// No description provided for @estimatedSize.
  ///
  /// In uz, this message translates to:
  /// **'Taxminiy: {size}'**
  String estimatedSize(String size);

  /// No description provided for @finalSize.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy oʻlcham'**
  String get finalSize;

  /// No description provided for @subtotalCleaning.
  ///
  /// In uz, this message translates to:
  /// **'Tozalash'**
  String get subtotalCleaning;

  /// No description provided for @additionalServices.
  ///
  /// In uz, this message translates to:
  /// **'Qoʻshimcha xizmatlar'**
  String get additionalServices;

  /// No description provided for @deliveryCharge.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketish / yetkazib berish'**
  String get deliveryCharge;

  /// No description provided for @discount.
  ///
  /// In uz, this message translates to:
  /// **'Chegirma'**
  String get discount;

  /// No description provided for @minimumTopUp.
  ///
  /// In uz, this message translates to:
  /// **'Minimal buyurtma uchun qoʻshimcha'**
  String get minimumTopUp;

  /// No description provided for @minimumOrderLabel.
  ///
  /// In uz, this message translates to:
  /// **'Minimal buyurtma'**
  String get minimumOrderLabel;

  /// No description provided for @orderValue.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma qiymati'**
  String get orderValue;

  /// No description provided for @total.
  ///
  /// In uz, this message translates to:
  /// **'Jami'**
  String get total;

  /// No description provided for @estimatedPrice.
  ///
  /// In uz, this message translates to:
  /// **'Taxminiy narx'**
  String get estimatedPrice;

  /// No description provided for @finalPrice.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx'**
  String get finalPrice;

  /// No description provided for @difference.
  ///
  /// In uz, this message translates to:
  /// **'Farq'**
  String get difference;

  /// No description provided for @estimateNote.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx oʻlchovdan keyin aniqlanadi.'**
  String get estimateNote;

  /// No description provided for @pickupAddress.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketish manzili'**
  String get pickupAddress;

  /// No description provided for @deliveryAddress.
  ///
  /// In uz, this message translates to:
  /// **'Yetkazib berish manzili'**
  String get deliveryAddress;

  /// No description provided for @selfDropoffLabel.
  ///
  /// In uz, this message translates to:
  /// **'Gilamlarni oʻzingiz olib borasiz va olib ketasiz'**
  String get selfDropoffLabel;

  /// No description provided for @yourNote.
  ///
  /// In uz, this message translates to:
  /// **'Izohingiz'**
  String get yourNote;

  /// No description provided for @cancelOrder.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmani bekor qilish'**
  String get cancelOrder;

  /// No description provided for @callFactory.
  ///
  /// In uz, this message translates to:
  /// **'Korxonaga qoʻngʻiroq'**
  String get callFactory;

  /// No description provided for @cancelReason.
  ///
  /// In uz, this message translates to:
  /// **'Bekor qilish sababi'**
  String get cancelReason;

  /// No description provided for @reasonHint.
  ///
  /// In uz, this message translates to:
  /// **'Sababini qisqacha yozing'**
  String get reasonHint;

  /// No description provided for @reasonTooShort.
  ///
  /// In uz, this message translates to:
  /// **'Kamida 3 ta belgi yozing.'**
  String get reasonTooShort;

  /// No description provided for @cancellationReason.
  ///
  /// In uz, this message translates to:
  /// **'Sabab: {reason}'**
  String cancellationReason(String reason);

  /// No description provided for @orderCancelled.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma bekor qilindi'**
  String get orderCancelled;

  /// No description provided for @createdAtLabel.
  ///
  /// In uz, this message translates to:
  /// **'Yaratilgan: {date}'**
  String createdAtLabel(String date);

  /// No description provided for @cannotCancelHint.
  ///
  /// In uz, this message translates to:
  /// **'Bekor qilish uchun korxonaga qoʻngʻiroq qiling.'**
  String get cannotCancelHint;

  /// No description provided for @finalPriceExplain.
  ///
  /// In uz, this message translates to:
  /// **'Gilamlaringiz oʻlchandi. Narxni tasdiqlasangiz, yuvish boshlanadi.'**
  String get finalPriceExplain;

  /// No description provided for @confirmPrice.
  ///
  /// In uz, this message translates to:
  /// **'Narxni tasdiqlash'**
  String get confirmPrice;

  /// No description provided for @declinePrice.
  ///
  /// In uz, this message translates to:
  /// **'Rad etish'**
  String get declinePrice;

  /// No description provided for @confirmPriceQuestion.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx {amount}. Tasdiqlaysizmi?'**
  String confirmPriceQuestion(String amount);

  /// No description provided for @declineTitle.
  ///
  /// In uz, this message translates to:
  /// **'Narxni rad etish'**
  String get declineTitle;

  /// No description provided for @declineExplain.
  ///
  /// In uz, this message translates to:
  /// **'Rad etsangiz, buyurtma bekor qilinadi. Gilamlarni qaytarish boʻyicha korxona siz bilan bogʻlanadi.'**
  String get declineExplain;

  /// No description provided for @priceConfirmedToast.
  ///
  /// In uz, this message translates to:
  /// **'Narx tasdiqlandi. Yuvish tez orada boshlanadi.'**
  String get priceConfirmedToast;

  /// No description provided for @wizardTitle.
  ///
  /// In uz, this message translates to:
  /// **'Yangi buyurtma'**
  String get wizardTitle;

  /// No description provided for @stepServices.
  ///
  /// In uz, this message translates to:
  /// **'Xizmatlar'**
  String get stepServices;

  /// No description provided for @stepFulfilment.
  ///
  /// In uz, this message translates to:
  /// **'Topshirish'**
  String get stepFulfilment;

  /// No description provided for @stepReview.
  ///
  /// In uz, this message translates to:
  /// **'Tasdiqlash'**
  String get stepReview;

  /// No description provided for @addService.
  ///
  /// In uz, this message translates to:
  /// **'Qoʻshish'**
  String get addService;

  /// No description provided for @length.
  ///
  /// In uz, this message translates to:
  /// **'Uzunligi'**
  String get length;

  /// No description provided for @width.
  ///
  /// In uz, this message translates to:
  /// **'Eni'**
  String get width;

  /// No description provided for @area.
  ///
  /// In uz, this message translates to:
  /// **'Maydon'**
  String get area;

  /// No description provided for @quantity.
  ///
  /// In uz, this message translates to:
  /// **'Miqdor'**
  String get quantity;

  /// No description provided for @removeLine.
  ///
  /// In uz, this message translates to:
  /// **'Olib tashlash'**
  String get removeLine;

  /// No description provided for @needMainService.
  ///
  /// In uz, this message translates to:
  /// **'Kamida bitta tozalash xizmatini tanlang.'**
  String get needMainService;

  /// No description provided for @sizeInvalid.
  ///
  /// In uz, this message translates to:
  /// **'Metrda kiriting, masalan 3.60'**
  String get sizeInvalid;

  /// No description provided for @quantityInvalid.
  ///
  /// In uz, this message translates to:
  /// **'Butun son kiriting.'**
  String get quantityInvalid;

  /// No description provided for @fulfilmentTitle.
  ///
  /// In uz, this message translates to:
  /// **'Gilamlarni qanday topshirasiz?'**
  String get fulfilmentTitle;

  /// No description provided for @pickupOption.
  ///
  /// In uz, this message translates to:
  /// **'Uydan olib ketish'**
  String get pickupOption;

  /// No description provided for @pickupOptionHint.
  ///
  /// In uz, this message translates to:
  /// **'Korxona gilamlarni uyingizdan olib ketadi'**
  String get pickupOptionHint;

  /// No description provided for @deliveryOption.
  ///
  /// In uz, this message translates to:
  /// **'Uyga yetkazib berish'**
  String get deliveryOption;

  /// No description provided for @deliveryOptionHint.
  ///
  /// In uz, this message translates to:
  /// **'Tayyor gilamlar uyingizga keltiriladi'**
  String get deliveryOptionHint;

  /// No description provided for @fulfilmentNotOffered.
  ///
  /// In uz, this message translates to:
  /// **'Bu korxona olib ketish va yetkazib berish xizmatini koʻrsatmaydi — gilamlarni oʻzingiz olib borasiz.'**
  String get fulfilmentNotOffered;

  /// No description provided for @chooseAddress.
  ///
  /// In uz, this message translates to:
  /// **'Manzilni tanlang'**
  String get chooseAddress;

  /// No description provided for @addAddress.
  ///
  /// In uz, this message translates to:
  /// **'Manzil qoʻshish'**
  String get addAddress;

  /// No description provided for @deliveryChargeNote.
  ///
  /// In uz, this message translates to:
  /// **'Korxonaning olib ketish / yetkazish xizmati narxi hisobga qoʻshiladi.'**
  String get deliveryChargeNote;

  /// No description provided for @noteToFactory.
  ///
  /// In uz, this message translates to:
  /// **'Korxonaga izoh (ixtiyoriy)'**
  String get noteToFactory;

  /// No description provided for @orderPlaced.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma yuborildi!'**
  String get orderPlaced;

  /// No description provided for @orderPlacedExplain.
  ///
  /// In uz, this message translates to:
  /// **'Korxona buyurtmani koʻrib chiqadi. Holatini shu yerda kuzatib borasiz.'**
  String get orderPlacedExplain;

  /// No description provided for @estimateUpdating.
  ///
  /// In uz, this message translates to:
  /// **'Hisoblanmoqda…'**
  String get estimateUpdating;

  /// No description provided for @estimateTitle.
  ///
  /// In uz, this message translates to:
  /// **'Taxminiy hisob'**
  String get estimateTitle;

  /// No description provided for @estimateUnavailable.
  ///
  /// In uz, this message translates to:
  /// **'Hozircha hisoblab boʻlmadi.'**
  String get estimateUnavailable;

  /// No description provided for @estimateEmpty.
  ///
  /// In uz, this message translates to:
  /// **'Xizmat qoʻshing — narx shu yerda hisoblanadi.'**
  String get estimateEmpty;

  /// No description provided for @chooseFactoryFirst.
  ///
  /// In uz, this message translates to:
  /// **'Avval xizmat koʻrsatuvchi korxonani tanlang.'**
  String get chooseFactoryFirst;

  /// No description provided for @addresses.
  ///
  /// In uz, this message translates to:
  /// **'Manzillar'**
  String get addresses;

  /// No description provided for @addressNew.
  ///
  /// In uz, this message translates to:
  /// **'Yangi manzil'**
  String get addressNew;

  /// No description provided for @addressEdit.
  ///
  /// In uz, this message translates to:
  /// **'Manzilni tahrirlash'**
  String get addressEdit;

  /// No description provided for @addressTitle.
  ///
  /// In uz, this message translates to:
  /// **'Nomi'**
  String get addressTitle;

  /// No description provided for @titleHome.
  ///
  /// In uz, this message translates to:
  /// **'Uy'**
  String get titleHome;

  /// No description provided for @titleWork.
  ///
  /// In uz, this message translates to:
  /// **'Ish'**
  String get titleWork;

  /// No description provided for @titleOther.
  ///
  /// In uz, this message translates to:
  /// **'Boshqa'**
  String get titleOther;

  /// No description provided for @addressLine.
  ///
  /// In uz, this message translates to:
  /// **'Manzil'**
  String get addressLine;

  /// No description provided for @addressLineHint.
  ///
  /// In uz, this message translates to:
  /// **'Shahar, tuman, koʻcha, uy'**
  String get addressLineHint;

  /// No description provided for @apartment.
  ///
  /// In uz, this message translates to:
  /// **'Xonadon'**
  String get apartment;

  /// No description provided for @entrance.
  ///
  /// In uz, this message translates to:
  /// **'Podʼezd'**
  String get entrance;

  /// No description provided for @floor.
  ///
  /// In uz, this message translates to:
  /// **'Qavat'**
  String get floor;

  /// No description provided for @deliveryNotes.
  ///
  /// In uz, this message translates to:
  /// **'Kuryer uchun izoh'**
  String get deliveryNotes;

  /// No description provided for @pickOnMap.
  ///
  /// In uz, this message translates to:
  /// **'Xaritada belgilang'**
  String get pickOnMap;

  /// No description provided for @mapHint.
  ///
  /// In uz, this message translates to:
  /// **'Xaritani suring — belgi markazda turadi'**
  String get mapHint;

  /// No description provided for @defaultBadge.
  ///
  /// In uz, this message translates to:
  /// **'Asosiy'**
  String get defaultBadge;

  /// No description provided for @makeDefault.
  ///
  /// In uz, this message translates to:
  /// **'Asosiy qilish'**
  String get makeDefault;

  /// No description provided for @deleteAddress.
  ///
  /// In uz, this message translates to:
  /// **'Manzilni oʻchirish'**
  String get deleteAddress;

  /// No description provided for @deleteAddressConfirm.
  ///
  /// In uz, this message translates to:
  /// **'Bu manzil oʻchirilsinmi? Avvalgi buyurtmalardagi manzil saqlanib qoladi.'**
  String get deleteAddressConfirm;

  /// No description provided for @noAddresses.
  ///
  /// In uz, this message translates to:
  /// **'Manzillar yoʻq'**
  String get noAddresses;

  /// No description provided for @noAddressesHint.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketish yoki yetkazib berish uchun manzil qoʻshing.'**
  String get noAddressesHint;

  /// No description provided for @addressSaved.
  ///
  /// In uz, this message translates to:
  /// **'Manzil saqlandi'**
  String get addressSaved;

  /// No description provided for @addressDeleted.
  ///
  /// In uz, this message translates to:
  /// **'Manzil oʻchirildi'**
  String get addressDeleted;

  /// No description provided for @editProfile.
  ///
  /// In uz, this message translates to:
  /// **'Profilni tahrirlash'**
  String get editProfile;

  /// No description provided for @firstName.
  ///
  /// In uz, this message translates to:
  /// **'Ism'**
  String get firstName;

  /// No description provided for @lastName.
  ///
  /// In uz, this message translates to:
  /// **'Familiya'**
  String get lastName;

  /// No description provided for @displayName.
  ///
  /// In uz, this message translates to:
  /// **'Koʻrinadigan ism'**
  String get displayName;

  /// No description provided for @language.
  ///
  /// In uz, this message translates to:
  /// **'Til'**
  String get language;

  /// No description provided for @languageUz.
  ///
  /// In uz, this message translates to:
  /// **'Oʻzbekcha'**
  String get languageUz;

  /// No description provided for @languageRu.
  ///
  /// In uz, this message translates to:
  /// **'Русский'**
  String get languageRu;

  /// No description provided for @privacy.
  ///
  /// In uz, this message translates to:
  /// **'Maxfiylik'**
  String get privacy;

  /// No description provided for @account.
  ///
  /// In uz, this message translates to:
  /// **'Hisob'**
  String get account;

  /// No description provided for @changePassword.
  ///
  /// In uz, this message translates to:
  /// **'Parolni oʻzgartirish'**
  String get changePassword;

  /// No description provided for @currentPassword.
  ///
  /// In uz, this message translates to:
  /// **'Joriy parol'**
  String get currentPassword;

  /// No description provided for @newPassword.
  ///
  /// In uz, this message translates to:
  /// **'Yangi parol'**
  String get newPassword;

  /// No description provided for @passwordChanged.
  ///
  /// In uz, this message translates to:
  /// **'Parol oʻzgartirildi. Boshqa qurilmalardan chiqildi.'**
  String get passwordChanged;

  /// No description provided for @logout.
  ///
  /// In uz, this message translates to:
  /// **'Chiqish'**
  String get logout;

  /// No description provided for @logoutConfirm.
  ///
  /// In uz, this message translates to:
  /// **'Hisobdan chiqasizmi?'**
  String get logoutConfirm;

  /// No description provided for @phoneVerified.
  ///
  /// In uz, this message translates to:
  /// **'Tasdiqlangan'**
  String get phoneVerified;

  /// No description provided for @phoneNotVerified.
  ///
  /// In uz, this message translates to:
  /// **'Tasdiqlanmagan'**
  String get phoneNotVerified;

  /// No description provided for @phoneChangeNotice.
  ///
  /// In uz, this message translates to:
  /// **'Telefon raqamni hozircha ilovada oʻzgartirib boʻlmaydi.'**
  String get phoneChangeNotice;

  /// No description provided for @emailChangeNeedsPassword.
  ///
  /// In uz, this message translates to:
  /// **'E-mailni oʻzgartirish uchun joriy parolni kiriting.'**
  String get emailChangeNeedsPassword;

  /// No description provided for @memberSince.
  ///
  /// In uz, this message translates to:
  /// **'{date} dan beri mijoz'**
  String memberSince(String date);

  /// No description provided for @avatarCamera.
  ///
  /// In uz, this message translates to:
  /// **'Suratga olish'**
  String get avatarCamera;

  /// No description provided for @avatarGallery.
  ///
  /// In uz, this message translates to:
  /// **'Galereyadan tanlash'**
  String get avatarGallery;

  /// No description provided for @avatarRemove.
  ///
  /// In uz, this message translates to:
  /// **'Rasmni olib tashlash'**
  String get avatarRemove;

  /// No description provided for @avatarUploading.
  ///
  /// In uz, this message translates to:
  /// **'Yuklanmoqda… {percent}%'**
  String avatarUploading(String percent);

  /// No description provided for @avatarFailed.
  ///
  /// In uz, this message translates to:
  /// **'Rasm yuklanmadi.'**
  String get avatarFailed;

  /// No description provided for @avatarUpdated.
  ///
  /// In uz, this message translates to:
  /// **'Rasm yangilandi'**
  String get avatarUpdated;

  /// No description provided for @avatarRemoved.
  ///
  /// In uz, this message translates to:
  /// **'Rasm olib tashlandi'**
  String get avatarRemoved;

  /// No description provided for @profileSaved.
  ///
  /// In uz, this message translates to:
  /// **'Saqlandi'**
  String get profileSaved;

  /// No description provided for @version.
  ///
  /// In uz, this message translates to:
  /// **'Versiya {version}'**
  String version(String version);

  /// No description provided for @notificationsEmpty.
  ///
  /// In uz, this message translates to:
  /// **'Hozircha bildirishnomalar yoʻq'**
  String get notificationsEmpty;

  /// No description provided for @notificationsHint.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmangiz holati oʻzgarganda shu yerda koʻrasiz.'**
  String get notificationsHint;

  /// No description provided for @notifFinalPriced.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx aniqlandi: {amount}'**
  String notifFinalPriced(String amount);

  /// No description provided for @notifStatus.
  ///
  /// In uz, this message translates to:
  /// **'Holat: {status}'**
  String notifStatus(String status);

  /// No description provided for @notifPaymentReceived.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov qabul qilindi: {amount}'**
  String notifPaymentReceived(String amount);

  /// No description provided for @notifUnknown.
  ///
  /// In uz, this message translates to:
  /// **'Yangi xabar'**
  String get notifUnknown;

  /// No description provided for @notificationsMarkAllRead.
  ///
  /// In uz, this message translates to:
  /// **'Hammasini oʻqilgan deb belgilash'**
  String get notificationsMarkAllRead;

  /// No description provided for @pushInfo.
  ///
  /// In uz, this message translates to:
  /// **'Push-bildirishnomalarda faqat buyurtma raqami, fabrika nomi va buyurtma holati koʻrsatiladi. Ularni telefon sozlamalarida oʻchirishingiz mumkin; xabarlar ilovadagi “Bildirishnomalar” boʻlimida saqlanib qoladi.'**
  String get pushInfo;

  /// Phase 15 error message
  ///
  /// In uz, this message translates to:
  /// **'Server javob bermadi. Maʼlumot saqlangan boʻlishi mumkin — qayta yuborish xavfsiz: u ikki marta yozilmaydi.'**
  String get errorTimeoutSafeRetry;

  /// Phase 15 error message
  ///
  /// In uz, this message translates to:
  /// **'Fayl xizmati vaqtincha ishlamayapti. Hech narsa saqlanmadi — birozdan soʻng qayta urinib koʻring.'**
  String get errorStorageUnavailable;

  /// Phase 15 error message
  ///
  /// In uz, this message translates to:
  /// **'Xizmat vaqtincha ishlamayapti. Birozdan soʻng qayta urinib koʻring.'**
  String get errorServiceUnavailable;

  /// Phase 15 error message
  ///
  /// In uz, this message translates to:
  /// **'Soʻrov hali bajarilmoqda. Bir necha soniyadan soʻng qayta urinib koʻring — u ikki marta yozilmaydi.'**
  String get errorStillProcessing;

  /// Profile section heading for app settings (notifications, language, privacy)
  ///
  /// In uz, this message translates to:
  /// **'Ilova'**
  String get appSection;

  /// Notifications list group headings, by Tashkent calendar day
  ///
  /// In uz, this message translates to:
  /// **'Bugun'**
  String get notificationsToday;

  /// No description provided for @notificationsYesterday.
  ///
  /// In uz, this message translates to:
  /// **'Kecha'**
  String get notificationsYesterday;

  /// No description provided for @notificationsEarlier.
  ///
  /// In uz, this message translates to:
  /// **'Avvalroq'**
  String get notificationsEarlier;

  /// Footer button of paged lists
  ///
  /// In uz, this message translates to:
  /// **'Yana yuklash'**
  String get loadMore;

  /// Screen-reader label of loading placeholders
  ///
  /// In uz, this message translates to:
  /// **'Yuklanmoqda'**
  String get loading;

  /// New address: the map pin is still at the default centre (a warning; saving is still allowed)
  ///
  /// In uz, this message translates to:
  /// **'Belgi hali joyidan siljitilmagan. Xaritani surib, uni manzilingiz ustiga qoʻying.'**
  String get pinNotMoved;

  /// Confirmation before leaving the order wizard with something entered
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmadan chiqasizmi?'**
  String get wizardLeaveTitle;

  /// No description provided for @wizardLeaveMessage.
  ///
  /// In uz, this message translates to:
  /// **'Tanlangan xizmatlar va kiritilgan oʻlchamlar saqlanmaydi.'**
  String get wizardLeaveMessage;

  /// No description provided for @wizardLeave.
  ///
  /// In uz, this message translates to:
  /// **'Chiqish'**
  String get wizardLeave;

  /// No description provided for @wizardStay.
  ///
  /// In uz, this message translates to:
  /// **'Qolish'**
  String get wizardStay;

  /// The order button in the middle of the tab bar
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma'**
  String get orderAction;

  /// The lowest price of a square metre at a company
  ///
  /// In uz, this message translates to:
  /// **'{price} / m² dan'**
  String pricePerSqmFrom(String price);

  /// No description provided for @nearAndCheapFirst.
  ///
  /// In uz, this message translates to:
  /// **'Yaqin va arzonlari birinchi'**
  String get nearAndCheapFirst;

  /// No description provided for @cheapFirst.
  ///
  /// In uz, this message translates to:
  /// **'Eng arzonlari birinchi'**
  String get cheapFirst;

  /// No description provided for @allowLocationHint.
  ///
  /// In uz, this message translates to:
  /// **'Sizga yaqin korxonalarni koʻrsatishimiz uchun joylashuvga ruxsat bering.'**
  String get allowLocationHint;

  /// No description provided for @enableLocationHint.
  ///
  /// In uz, this message translates to:
  /// **'Sizga yaqin korxonalarni koʻrsatishimiz uchun telefonda joylashuvni yoqing.'**
  String get enableLocationHint;

  /// No description provided for @allowLocation.
  ///
  /// In uz, this message translates to:
  /// **'Ruxsat berish'**
  String get allowLocation;

  /// No description provided for @openSettings.
  ///
  /// In uz, this message translates to:
  /// **'Sozlamalarni ochish'**
  String get openSettings;

  /// No description provided for @areaQuestion.
  ///
  /// In uz, this message translates to:
  /// **'Gilamni qayerdan olib ketamiz?'**
  String get areaQuestion;

  /// No description provided for @areaQuestionHint.
  ///
  /// In uz, this message translates to:
  /// **'Tumaningizni tanlang: faqat sizga xizmat qiladigan korxonalarni koʻrsatamiz.'**
  String get areaQuestionHint;

  /// No description provided for @areaChoose.
  ///
  /// In uz, this message translates to:
  /// **'Tumanni tanlash'**
  String get areaChoose;

  /// No description provided for @areaChange.
  ///
  /// In uz, this message translates to:
  /// **'Oʻzgartirish'**
  String get areaChange;

  /// No description provided for @areaRegion.
  ///
  /// In uz, this message translates to:
  /// **'Viloyatni tanlang'**
  String get areaRegion;

  /// No description provided for @areaNotOpenYet.
  ///
  /// In uz, this message translates to:
  /// **'Hali ochilmagan'**
  String get areaNotOpenYet;

  /// No description provided for @areaClosedTitle.
  ///
  /// In uz, this message translates to:
  /// **'Hududingizda hali ishlamayapmiz'**
  String get areaClosedTitle;

  /// No description provided for @areaClosedHint.
  ///
  /// In uz, this message translates to:
  /// **'{district}: xizmat hali yoqilmagan. Ochilganda sizga xabar beramiz.'**
  String areaClosedHint(String district);

  /// No description provided for @areaTellMe.
  ///
  /// In uz, this message translates to:
  /// **'Ochilganda xabar bering'**
  String get areaTellMe;

  /// No description provided for @areaWaiting.
  ///
  /// In uz, this message translates to:
  /// **'{district}: ochilganda sizga xabar yuboramiz.'**
  String areaWaiting(String district);

  /// No description provided for @areaStopWaiting.
  ///
  /// In uz, this message translates to:
  /// **'Xabar kerak emas'**
  String get areaStopWaiting;

  /// No description provided for @areaChooseOther.
  ///
  /// In uz, this message translates to:
  /// **'Boshqa tuman tanlash'**
  String get areaChooseOther;

  /// No description provided for @areaNoCompanies.
  ///
  /// In uz, this message translates to:
  /// **'Bu tumanda hozir buyurtma oladigan korxona yoʻq.'**
  String get areaNoCompanies;

  /// No description provided for @areaDistrict.
  ///
  /// In uz, this message translates to:
  /// **'Tuman yoki shahar'**
  String get areaDistrict;

  /// No description provided for @areaDistrictRequired.
  ///
  /// In uz, this message translates to:
  /// **'Tumanni tanlang'**
  String get areaDistrictRequired;

  /// No description provided for @notifDistrictOpened.
  ///
  /// In uz, this message translates to:
  /// **'{district}: xizmat ochildi. Buyurtma berishingiz mumkin.'**
  String notifDistrictOpened(String district);

  /// No description provided for @errorDistrictNotOpen.
  ///
  /// In uz, this message translates to:
  /// **'Bu manzil joylashgan tumanda xizmat hali ochilmagan.'**
  String get errorDistrictNotOpen;

  /// No description provided for @errorDistrictNotServed.
  ///
  /// In uz, this message translates to:
  /// **'Bu korxona manzilingiz joylashgan tumanga xizmat qilmaydi. Boshqa korxona yoki manzilni tanlang.'**
  String get errorDistrictNotServed;

  /// No description provided for @errorDistrictRequired.
  ///
  /// In uz, this message translates to:
  /// **'Manzilingizda tuman koʻrsatilmagan. Manzilni tahrirlab, tumanni tanlang.'**
  String get errorDistrictRequired;

  /// No description provided for @startOrderTitle.
  ///
  /// In uz, this message translates to:
  /// **'Korxonani tanlang'**
  String get startOrderTitle;

  /// Read out for the red number on the Orders tab
  ///
  /// In uz, this message translates to:
  /// **'Narx tasdigʻini kutayotgan buyurtmalar: {count}'**
  String ordersAwaiting(int count);

  /// No description provided for @signInSubtitle.
  ///
  /// In uz, this message translates to:
  /// **'Telefon raqamingizni yozing, SMS orqali kod yuboramiz.'**
  String get signInSubtitle;

  /// No description provided for @privacyConsent.
  ///
  /// In uz, this message translates to:
  /// **'Davom etsangiz, {privacy} shartlariga rozilik bildirasiz.'**
  String privacyConsent(String privacy);

  /// No description provided for @smsCodeTitle.
  ///
  /// In uz, this message translates to:
  /// **'SMS kodni kiriting'**
  String get smsCodeTitle;

  /// No description provided for @smsCodeSent.
  ///
  /// In uz, this message translates to:
  /// **'Kod {phone} raqamiga SMS orqali yuborildi.'**
  String smsCodeSent(String phone);

  /// No description provided for @codeLabel.
  ///
  /// In uz, this message translates to:
  /// **'6 xonali kod'**
  String get codeLabel;

  /// No description provided for @smsResendIn.
  ///
  /// In uz, this message translates to:
  /// **'Kodni {time} dan keyin qayta soʻrash mumkin.'**
  String smsResendIn(String time);

  /// No description provided for @smsNotReceived.
  ///
  /// In uz, this message translates to:
  /// **'Kod kelmadimi?'**
  String get smsNotReceived;

  /// No description provided for @smsResend.
  ///
  /// In uz, this message translates to:
  /// **'Kodni qayta yuborish'**
  String get smsResend;

  /// No description provided for @smsUnavailable.
  ///
  /// In uz, this message translates to:
  /// **'SMS hozircha ishlamayapti. Telegram orqali kiring.'**
  String get smsUnavailable;

  /// No description provided for @smsExpired.
  ///
  /// In uz, this message translates to:
  /// **'Kod eskirdi. Yangi kod soʻrang.'**
  String get smsExpired;

  /// No description provided for @smsNoCodeCopied.
  ///
  /// In uz, this message translates to:
  /// **'6 xonali kod nusxalanmagan. SMSdagi kodni nusxalang.'**
  String get smsNoCodeCopied;

  /// No description provided for @nameTitle.
  ///
  /// In uz, this message translates to:
  /// **'Tanishib olaylik'**
  String get nameTitle;

  /// No description provided for @nameSubtitle.
  ///
  /// In uz, this message translates to:
  /// **'Raqamingiz tasdiqlandi. Korxona sizga qanday murojaat qilsin?'**
  String get nameSubtitle;

  /// No description provided for @nameHint.
  ///
  /// In uz, this message translates to:
  /// **'Masalan, Dilnoza'**
  String get nameHint;

  /// No description provided for @nameStart.
  ///
  /// In uz, this message translates to:
  /// **'Boshlash'**
  String get nameStart;

  /// No description provided for @telegramEnterCode.
  ///
  /// In uz, this message translates to:
  /// **'Kodni kiritish'**
  String get telegramEnterCode;

  /// No description provided for @telegramOpenFirst.
  ///
  /// In uz, this message translates to:
  /// **'Avval Telegramni ochib, botda “Start”ni bosing.'**
  String get telegramOpenFirst;

  /// No description provided for @confirmPriceBadge.
  ///
  /// In uz, this message translates to:
  /// **'Narxni tasdiqlang'**
  String get confirmPriceBadge;

  /// No description provided for @progressAccepted.
  ///
  /// In uz, this message translates to:
  /// **'Qabul qilindi'**
  String get progressAccepted;

  /// No description provided for @progressWashed.
  ///
  /// In uz, this message translates to:
  /// **'Yuvildi'**
  String get progressWashed;

  /// No description provided for @finalPriceBannerTitle.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx tayyor — tasdiqlang'**
  String get finalPriceBannerTitle;

  /// No description provided for @currency.
  ///
  /// In uz, this message translates to:
  /// **'soʻm'**
  String get currency;

  /// No description provided for @addMore.
  ///
  /// In uz, this message translates to:
  /// **'Yana qoʻshish'**
  String get addMore;

  /// No description provided for @extraService.
  ///
  /// In uz, this message translates to:
  /// **'Qoʻshimcha xizmat · {price}'**
  String extraService(String price);

  /// No description provided for @choose.
  ///
  /// In uz, this message translates to:
  /// **'Tanlash'**
  String get choose;

  /// No description provided for @estimateNoteMeasured.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx korxonada oʻlchangandan keyin aniqlanadi.'**
  String get estimateNoteMeasured;

  /// No description provided for @timelineAwaiting.
  ///
  /// In uz, this message translates to:
  /// **'Oʻlchandi — narxni tasdiqlang'**
  String get timelineAwaiting;

  /// No description provided for @avatarChange.
  ///
  /// In uz, this message translates to:
  /// **'Rasmni oʻzgartirish'**
  String get avatarChange;

  /// No description provided for @privacyData.
  ///
  /// In uz, this message translates to:
  /// **'Biz faqat buyurtma uchun zarur maʼlumotlarni saqlaymiz: ismingiz, telefon raqamingiz, manzillaringiz va buyurtmalaringiz.'**
  String get privacyData;

  /// No description provided for @privacyAddresses.
  ///
  /// In uz, this message translates to:
  /// **'Manzillaringizni faqat siz koʻrasiz; korxona faqat buyurtmangizga biriktirilgan manzilni koʻradi.'**
  String get privacyAddresses;

  /// No description provided for @privacyKey.
  ///
  /// In uz, this message translates to:
  /// **'Kirish kaliti faqat shu qurilmaning himoyalangan xotirasida turadi.'**
  String get privacyKey;

  /// No description provided for @privacyNoAds.
  ///
  /// In uz, this message translates to:
  /// **'Ilova shaxsiy maʼlumotlaringizni reklama yoki analitika uchun uzatmaydi.'**
  String get privacyNoAds;

  /// No description provided for @reviewQuestion.
  ///
  /// In uz, this message translates to:
  /// **'Xizmat sizga yoqdimi?'**
  String get reviewQuestion;

  /// No description provided for @reviewHint.
  ///
  /// In uz, this message translates to:
  /// **'Yulduz qoʻying. Bahoyingiz boshqa mijozlarga korxona tanlashda yordam beradi.'**
  String get reviewHint;

  /// No description provided for @sendReview.
  ///
  /// In uz, this message translates to:
  /// **'Bahoni yuborish'**
  String get sendReview;

  /// No description provided for @reviewThanks.
  ///
  /// In uz, this message translates to:
  /// **'Bahoyingiz uchun rahmat!'**
  String get reviewThanks;

  /// No description provided for @yourReview.
  ///
  /// In uz, this message translates to:
  /// **'Sizning bahoyingiz'**
  String get yourReview;

  /// No description provided for @errorAlreadyReviewed.
  ///
  /// In uz, this message translates to:
  /// **'Bu buyurtmaga baho qoʻyilgan.'**
  String get errorAlreadyReviewed;

  /// Read out for the stars of a review
  ///
  /// In uz, this message translates to:
  /// **'5 yulduzdan {stars} tasi'**
  String starsOf(int stars);

  /// Read out for a company's rating
  ///
  /// In uz, this message translates to:
  /// **'Baho: 5 dan {average}, baholaganlar: {count}'**
  String ratingSemantics(String average, int count);
}

class _AppLocalizationsDelegate extends LocalizationsDelegate<AppLocalizations> {
  const _AppLocalizationsDelegate();

  @override
  Future<AppLocalizations> load(Locale locale) {
    return SynchronousFuture<AppLocalizations>(lookupAppLocalizations(locale));
  }

  @override
  bool isSupported(Locale locale) => <String>['ru', 'uz'].contains(locale.languageCode);

  @override
  bool shouldReload(_AppLocalizationsDelegate old) => false;
}

AppLocalizations lookupAppLocalizations(Locale locale) {
  // Lookup logic when only language code is specified.
  switch (locale.languageCode) {
    case 'ru':
      return AppLocalizationsRu();
    case 'uz':
      return AppLocalizationsUz();
  }

  throw FlutterError(
    'AppLocalizations.delegate failed to load unsupported locale "$locale". This is likely '
    'an issue with the localizations generation tool. Please file an issue '
    'on GitHub with a reproducible sample app and the gen-l10n configuration '
    'that was used.',
  );
}
