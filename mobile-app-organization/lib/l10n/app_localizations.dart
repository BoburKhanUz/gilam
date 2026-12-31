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
  /// **'Gilam korxona'**
  String get appName;

  /// No description provided for @devBadge.
  ///
  /// In uz, this message translates to:
  /// **'DEV'**
  String get devBadge;

  /// No description provided for @configErrorTitle.
  ///
  /// In uz, this message translates to:
  /// **'Ilova sozlamalari notoʻgʻri'**
  String get configErrorTitle;

  /// No description provided for @loading.
  ///
  /// In uz, this message translates to:
  /// **'Yuklanmoqda…'**
  String get loading;

  /// No description provided for @retry.
  ///
  /// In uz, this message translates to:
  /// **'Qayta urinib koʻrish'**
  String get retry;

  /// No description provided for @save.
  ///
  /// In uz, this message translates to:
  /// **'Saqlash'**
  String get save;

  /// No description provided for @saved.
  ///
  /// In uz, this message translates to:
  /// **'Saqlandi'**
  String get saved;

  /// No description provided for @back.
  ///
  /// In uz, this message translates to:
  /// **'Orqaga'**
  String get back;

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

  /// No description provided for @clear.
  ///
  /// In uz, this message translates to:
  /// **'Tozalash'**
  String get clear;

  /// No description provided for @seeAll.
  ///
  /// In uz, this message translates to:
  /// **'Barchasi'**
  String get seeAll;

  /// No description provided for @loadMore.
  ///
  /// In uz, this message translates to:
  /// **'Yana yuklash'**
  String get loadMore;

  /// No description provided for @optional.
  ///
  /// In uz, this message translates to:
  /// **'Ixtiyoriy'**
  String get optional;

  /// No description provided for @none.
  ///
  /// In uz, this message translates to:
  /// **'Yoʻq'**
  String get none;

  /// No description provided for @never.
  ///
  /// In uz, this message translates to:
  /// **'Hech qachon'**
  String get never;

  /// No description provided for @copied.
  ///
  /// In uz, this message translates to:
  /// **'Nusxa olindi'**
  String get copied;

  /// No description provided for @requiredField.
  ///
  /// In uz, this message translates to:
  /// **'Toʻldirish shart.'**
  String get requiredField;

  /// No description provided for @currency.
  ///
  /// In uz, this message translates to:
  /// **'soʻm'**
  String get currency;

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

  /// No description provided for @unitFixed.
  ///
  /// In uz, this message translates to:
  /// **'Qatʼiy narx'**
  String get unitFixed;

  /// No description provided for @amount.
  ///
  /// In uz, this message translates to:
  /// **'Summa'**
  String get amount;

  /// No description provided for @amountInvalid.
  ///
  /// In uz, this message translates to:
  /// **'Butun soʻmda summa kiriting.'**
  String get amountInvalid;

  /// No description provided for @price.
  ///
  /// In uz, this message translates to:
  /// **'Narx'**
  String get price;

  /// No description provided for @description.
  ///
  /// In uz, this message translates to:
  /// **'Tavsif'**
  String get description;

  /// No description provided for @email.
  ///
  /// In uz, this message translates to:
  /// **'Elektron pochta'**
  String get email;

  /// No description provided for @emailInvalid.
  ///
  /// In uz, this message translates to:
  /// **'Elektron pochta notoʻgʻri.'**
  String get emailInvalid;

  /// No description provided for @phone.
  ///
  /// In uz, this message translates to:
  /// **'Telefon raqam'**
  String get phone;

  /// No description provided for @phoneHint.
  ///
  /// In uz, this message translates to:
  /// **'XX XXX XX XX'**
  String get phoneHint;

  /// No description provided for @phoneInvalid.
  ///
  /// In uz, this message translates to:
  /// **'Raqamni toʻliq kiriting: +998 XX XXX XX XX'**
  String get phoneInvalid;

  /// No description provided for @address.
  ///
  /// In uz, this message translates to:
  /// **'Manzil'**
  String get address;

  /// No description provided for @fullName.
  ///
  /// In uz, this message translates to:
  /// **'Ism va familiya'**
  String get fullName;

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

  /// No description provided for @nameTooShort.
  ///
  /// In uz, this message translates to:
  /// **'Kamida 2 ta harf.'**
  String get nameTooShort;

  /// No description provided for @reason.
  ///
  /// In uz, this message translates to:
  /// **'Sabab'**
  String get reason;

  /// No description provided for @today.
  ///
  /// In uz, this message translates to:
  /// **'Bugun'**
  String get today;

  /// No description provided for @last7Days.
  ///
  /// In uz, this message translates to:
  /// **'7 kun'**
  String get last7Days;

  /// No description provided for @last30Days.
  ///
  /// In uz, this message translates to:
  /// **'30 kun'**
  String get last30Days;

  /// No description provided for @allTime.
  ///
  /// In uz, this message translates to:
  /// **'Hammasi'**
  String get allTime;

  /// No description provided for @active.
  ///
  /// In uz, this message translates to:
  /// **'Faol'**
  String get active;

  /// No description provided for @inactive.
  ///
  /// In uz, this message translates to:
  /// **'Faol emas'**
  String get inactive;

  /// No description provided for @activate.
  ///
  /// In uz, this message translates to:
  /// **'Faollashtirish'**
  String get activate;

  /// No description provided for @deactivate.
  ///
  /// In uz, this message translates to:
  /// **'Toʻxtatish'**
  String get deactivate;

  /// No description provided for @current.
  ///
  /// In uz, this message translates to:
  /// **'hozirgi'**
  String get current;

  /// No description provided for @offlineBanner.
  ///
  /// In uz, this message translates to:
  /// **'Internet yoʻq — maʼlumotlar yangilanmagan boʻlishi mumkin. Amallar internet qaytganda ishlaydi.'**
  String get offlineBanner;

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
  /// **'Bu amal uchun ruxsatingiz yoʻq.'**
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

  /// No description provided for @errorRule.
  ///
  /// In uz, this message translates to:
  /// **'Amalni bajarib boʻlmadi.'**
  String get errorRule;

  /// No description provided for @errorRateLimited.
  ///
  /// In uz, this message translates to:
  /// **'Juda koʻp urinish. Biroz kuting.'**
  String get errorRateLimited;

  /// No description provided for @errorUnknown.
  ///
  /// In uz, this message translates to:
  /// **'Nimadir xato ketdi.'**
  String get errorUnknown;

  /// No description provided for @errorCustomerBlocked.
  ///
  /// In uz, this message translates to:
  /// **'Bu mijoz bloklangan — yangi buyurtma olinmaydi.'**
  String get errorCustomerBlocked;

  /// No description provided for @sessionExpired.
  ///
  /// In uz, this message translates to:
  /// **'Sessiya tugadi. Qaytadan kiring.'**
  String get sessionExpired;

  /// No description provided for @invalidCredentials.
  ///
  /// In uz, this message translates to:
  /// **'Telefon raqam yoki parol notoʻgʻri.'**
  String get invalidCredentials;

  /// No description provided for @accountNoAccess.
  ///
  /// In uz, this message translates to:
  /// **'Bu ilova korxona xodimlari uchun. Hisobingizda faol korxona ruxsati yoʻq — egasiga murojaat qiling.'**
  String get accountNoAccess;

  /// No description provided for @accountForAdminPanel.
  ///
  /// In uz, this message translates to:
  /// **'Bu hisob administrator paneli uchun. Ilovaga korxona xodimi hisobi bilan kiring.'**
  String get accountForAdminPanel;

  /// No description provided for @signInTitle.
  ///
  /// In uz, this message translates to:
  /// **'Korxona hisobiga kirish'**
  String get signInTitle;

  /// No description provided for @signInSubtitle.
  ///
  /// In uz, this message translates to:
  /// **'Korxona egasi yoki xodimi sifatida kiring.'**
  String get signInSubtitle;

  /// No description provided for @password.
  ///
  /// In uz, this message translates to:
  /// **'Parol'**
  String get password;

  /// No description provided for @signIn.
  ///
  /// In uz, this message translates to:
  /// **'Kirish'**
  String get signIn;

  /// No description provided for @loginWithEmail.
  ///
  /// In uz, this message translates to:
  /// **'Elektron pochta bilan kirish'**
  String get loginWithEmail;

  /// No description provided for @loginWithPhone.
  ///
  /// In uz, this message translates to:
  /// **'Telefon raqam bilan kirish'**
  String get loginWithPhone;

  /// No description provided for @forgotPasswordHint.
  ///
  /// In uz, this message translates to:
  /// **'Parolni unutdingizmi? Korxona egasi yangi parol oʻrnatib beradi.'**
  String get forgotPasswordHint;

  /// No description provided for @navHome.
  ///
  /// In uz, this message translates to:
  /// **'Bosh sahifa'**
  String get navHome;

  /// No description provided for @navOrders.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmalar'**
  String get navOrders;

  /// No description provided for @navCustomers.
  ///
  /// In uz, this message translates to:
  /// **'Mijozlar'**
  String get navCustomers;

  /// No description provided for @navPayments.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlovlar'**
  String get navPayments;

  /// No description provided for @navMore.
  ///
  /// In uz, this message translates to:
  /// **'Koʻproq'**
  String get navMore;

  /// No description provided for @roleOwner.
  ///
  /// In uz, this message translates to:
  /// **'Egasi'**
  String get roleOwner;

  /// No description provided for @roleEmployee.
  ///
  /// In uz, this message translates to:
  /// **'Xodim'**
  String get roleEmployee;

  /// No description provided for @actorCustomer.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz'**
  String get actorCustomer;

  /// No description provided for @factorySuspended.
  ///
  /// In uz, this message translates to:
  /// **'Korxona vaqtincha toʻxtatilgan. Platforma maʼmuriyatiga murojaat qiling.'**
  String get factorySuspended;

  /// No description provided for @noPermissionsTitle.
  ///
  /// In uz, this message translates to:
  /// **'Sizga hali ruxsat berilmagan'**
  String get noPermissionsTitle;

  /// No description provided for @noPermissionsHint.
  ///
  /// In uz, this message translates to:
  /// **'Korxona egasiga murojaat qiling — u sizga kerakli ruxsatlarni beradi.'**
  String get noPermissionsHint;

  /// No description provided for @workQueue.
  ///
  /// In uz, this message translates to:
  /// **'Bugungi ish'**
  String get workQueue;

  /// No description provided for @workQueueEmpty.
  ///
  /// In uz, this message translates to:
  /// **'Hozircha kutayotgan ish yoʻq'**
  String get workQueueEmpty;

  /// No description provided for @byStatus.
  ///
  /// In uz, this message translates to:
  /// **'Holatlar boʻyicha'**
  String get byStatus;

  /// No description provided for @newOrder.
  ///
  /// In uz, this message translates to:
  /// **'Yangi buyurtma'**
  String get newOrder;

  /// No description provided for @newCustomer.
  ///
  /// In uz, this message translates to:
  /// **'Yangi mijoz'**
  String get newCustomer;

  /// No description provided for @cashCollected.
  ///
  /// In uz, this message translates to:
  /// **'Qabul qilingan pul'**
  String get cashCollected;

  /// No description provided for @netCash.
  ///
  /// In uz, this message translates to:
  /// **'Sof tushum'**
  String get netCash;

  /// No description provided for @receivables.
  ///
  /// In uz, this message translates to:
  /// **'Mijozlar qarzi'**
  String get receivables;

  /// No description provided for @ordersWithBalance.
  ///
  /// In uz, this message translates to:
  /// **'{count} ta buyurtma'**
  String ordersWithBalance(int count);

  /// No description provided for @report.
  ///
  /// In uz, this message translates to:
  /// **'Hisobot'**
  String get report;

  /// No description provided for @attentionNeedsAcceptance.
  ///
  /// In uz, this message translates to:
  /// **'Qabul qilishni kutmoqda'**
  String get attentionNeedsAcceptance;

  /// No description provided for @attentionNeedsMeasurement.
  ///
  /// In uz, this message translates to:
  /// **'Oʻlchash kerak'**
  String get attentionNeedsMeasurement;

  /// No description provided for @attentionAwaitingConfirmation.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz tasdigʻi kutilmoqda'**
  String get attentionAwaitingConfirmation;

  /// No description provided for @attentionReadyToWash.
  ///
  /// In uz, this message translates to:
  /// **'Yuvishga tayyor'**
  String get attentionReadyToWash;

  /// No description provided for @attentionReadyForDelivery.
  ///
  /// In uz, this message translates to:
  /// **'Yetkazib berishga tayyor'**
  String get attentionReadyForDelivery;

  /// No description provided for @attentionReadyForCollection.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketishni kutmoqda'**
  String get attentionReadyForCollection;

  /// No description provided for @attentionOutstanding.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov kutilmoqda'**
  String get attentionOutstanding;

  /// No description provided for @statusPending.
  ///
  /// In uz, this message translates to:
  /// **'Yangi'**
  String get statusPending;

  /// No description provided for @statusAccepted.
  ///
  /// In uz, this message translates to:
  /// **'Qabul qilindi'**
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
  /// **'Yuvishda'**
  String get statusWashing;

  /// No description provided for @statusDrying.
  ///
  /// In uz, this message translates to:
  /// **'Quritishda'**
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
  /// **'Nomaʼlum holat'**
  String get statusUnknown;

  /// No description provided for @advancePickup.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketishga chiqildi'**
  String get advancePickup;

  /// No description provided for @advanceReceived.
  ///
  /// In uz, this message translates to:
  /// **'Korxonaga keltirildi'**
  String get advanceReceived;

  /// No description provided for @advanceMeasuring.
  ///
  /// In uz, this message translates to:
  /// **'Oʻlchashni boshlash'**
  String get advanceMeasuring;

  /// No description provided for @advanceWashing.
  ///
  /// In uz, this message translates to:
  /// **'Yuvishni boshlash'**
  String get advanceWashing;

  /// No description provided for @advanceDrying.
  ///
  /// In uz, this message translates to:
  /// **'Quritishga oʻtkazish'**
  String get advanceDrying;

  /// No description provided for @advanceReady.
  ///
  /// In uz, this message translates to:
  /// **'Tayyor deb belgilash'**
  String get advanceReady;

  /// No description provided for @advanceDelivering.
  ///
  /// In uz, this message translates to:
  /// **'Yetkazib berishga chiqarish'**
  String get advanceDelivering;

  /// No description provided for @advanceCompleted.
  ///
  /// In uz, this message translates to:
  /// **'Topshirildi — yakunlash'**
  String get advanceCompleted;

  /// No description provided for @statusChanged.
  ///
  /// In uz, this message translates to:
  /// **'Holat: {status}'**
  String statusChanged(String status);

  /// No description provided for @workflowProgress.
  ///
  /// In uz, this message translates to:
  /// **'{step}-bosqich / {total}: {status}'**
  String workflowProgress(int step, int total, String status);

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

  /// No description provided for @methodCash.
  ///
  /// In uz, this message translates to:
  /// **'Naqd'**
  String get methodCash;

  /// No description provided for @methodCard.
  ///
  /// In uz, this message translates to:
  /// **'Karta'**
  String get methodCard;

  /// No description provided for @methodBankTransfer.
  ///
  /// In uz, this message translates to:
  /// **'Bank oʻtkazmasi'**
  String get methodBankTransfer;

  /// No description provided for @methodOnline.
  ///
  /// In uz, this message translates to:
  /// **'Onlayn'**
  String get methodOnline;

  /// No description provided for @kindMain.
  ///
  /// In uz, this message translates to:
  /// **'Asosiy xizmat'**
  String get kindMain;

  /// No description provided for @kindAdditional.
  ///
  /// In uz, this message translates to:
  /// **'Qoʻshimcha xizmat'**
  String get kindAdditional;

  /// No description provided for @kindDelivery.
  ///
  /// In uz, this message translates to:
  /// **'Yetkazib berish'**
  String get kindDelivery;

  /// No description provided for @searchOrdersHint.
  ///
  /// In uz, this message translates to:
  /// **'Raqam, mijoz ismi yoki telefon'**
  String get searchOrdersHint;

  /// No description provided for @filters.
  ///
  /// In uz, this message translates to:
  /// **'Saralash'**
  String get filters;

  /// No description provided for @filterWorkQueue.
  ///
  /// In uz, this message translates to:
  /// **'Ish navbati'**
  String get filterWorkQueue;

  /// No description provided for @filterStatus.
  ///
  /// In uz, this message translates to:
  /// **'Holat'**
  String get filterStatus;

  /// No description provided for @filterPayment.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov'**
  String get filterPayment;

  /// No description provided for @resetFilters.
  ///
  /// In uz, this message translates to:
  /// **'Tozalash'**
  String get resetFilters;

  /// No description provided for @showResults.
  ///
  /// In uz, this message translates to:
  /// **'Koʻrsatish'**
  String get showResults;

  /// No description provided for @ordersEmpty.
  ///
  /// In uz, this message translates to:
  /// **'Hozircha buyurtmalar yoʻq'**
  String get ordersEmpty;

  /// No description provided for @ordersNoMatch.
  ///
  /// In uz, this message translates to:
  /// **'Mos buyurtma topilmadi'**
  String get ordersNoMatch;

  /// No description provided for @ordersNoMatchHint.
  ///
  /// In uz, this message translates to:
  /// **'Qidiruv yoki saralashni oʻzgartiring.'**
  String get ordersNoMatchHint;

  /// No description provided for @sourceApp.
  ///
  /// In uz, this message translates to:
  /// **'Ilovadan'**
  String get sourceApp;

  /// No description provided for @sourceManual.
  ///
  /// In uz, this message translates to:
  /// **'Korxonada yaratilgan'**
  String get sourceManual;

  /// No description provided for @estimateShort.
  ///
  /// In uz, this message translates to:
  /// **'Taxminiy'**
  String get estimateShort;

  /// No description provided for @finalShort.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy'**
  String get finalShort;

  /// No description provided for @remainingAmount.
  ///
  /// In uz, this message translates to:
  /// **'Qoldiq: {amount}'**
  String remainingAmount(String amount);

  /// No description provided for @order.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma'**
  String get order;

  /// No description provided for @copyNumber.
  ///
  /// In uz, this message translates to:
  /// **'Raqamdan nusxa olish'**
  String get copyNumber;

  /// No description provided for @withPickup.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketish bilan'**
  String get withPickup;

  /// No description provided for @withDelivery.
  ///
  /// In uz, this message translates to:
  /// **'Yetkazib berish bilan'**
  String get withDelivery;

  /// No description provided for @awaitingCustomer.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz tasdigʻi kutilmoqda'**
  String get awaitingCustomer;

  /// No description provided for @awaitingCustomerHint.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx mijozga yuborildi. Mijoz tasdiqlagach yuvish boshlanadi.'**
  String get awaitingCustomerHint;

  /// No description provided for @noActionsForYou.
  ///
  /// In uz, this message translates to:
  /// **'Hozir bu buyurtma boʻyicha siz bajarishingiz mumkin boʻlgan amal yoʻq.'**
  String get noActionsForYou;

  /// No description provided for @accept.
  ///
  /// In uz, this message translates to:
  /// **'Qabul qilish'**
  String get accept;

  /// No description provided for @reject.
  ///
  /// In uz, this message translates to:
  /// **'Rad etish'**
  String get reject;

  /// No description provided for @rejectOrder.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmani rad etish'**
  String get rejectOrder;

  /// No description provided for @cancelOrder.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmani bekor qilish'**
  String get cancelOrder;

  /// No description provided for @reasonVisibleToCustomer.
  ///
  /// In uz, this message translates to:
  /// **'Sabab mijozga koʻrinadi.'**
  String get reasonVisibleToCustomer;

  /// No description provided for @orderAccepted.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma qabul qilindi'**
  String get orderAccepted;

  /// No description provided for @orderRejected.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma rad etildi'**
  String get orderRejected;

  /// No description provided for @orderCancelled.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma bekor qilindi'**
  String get orderCancelled;

  /// No description provided for @finalize.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narxni hisoblash'**
  String get finalize;

  /// No description provided for @finalizeTitle.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx hisoblansinmi?'**
  String get finalizeTitle;

  /// No description provided for @finalizeMessage.
  ///
  /// In uz, this message translates to:
  /// **'Oʻlchovlar boʻyicha yakuniy narx hisoblanadi va mijozga tasdiqlash uchun yuboriladi. Keyin oʻlchovlarni oʻzgartirib boʻlmaydi.'**
  String get finalizeMessage;

  /// No description provided for @finalPriceReady.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx hisoblandi'**
  String get finalPriceReady;

  /// No description provided for @confirmOnBehalf.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz nomidan tasdiqlash'**
  String get confirmOnBehalf;

  /// No description provided for @confirmOnBehalfTitle.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz narxni tasdiqladimi?'**
  String get confirmOnBehalfTitle;

  /// No description provided for @confirmOnBehalfMessage.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz yakuniy narxni (masalan, telefonda) tasdiqlagan boʻlsa davom eting.'**
  String get confirmOnBehalfMessage;

  /// No description provided for @finalPriceConfirmed.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx tasdiqlandi'**
  String get finalPriceConfirmed;

  /// No description provided for @recordPayment.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlovni qayd etish'**
  String get recordPayment;

  /// No description provided for @paymentRecorded.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov qayd etildi'**
  String get paymentRecorded;

  /// No description provided for @finalPrice.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx'**
  String get finalPrice;

  /// No description provided for @estimate.
  ///
  /// In uz, this message translates to:
  /// **'Taxminiy narx'**
  String get estimate;

  /// No description provided for @difference.
  ///
  /// In uz, this message translates to:
  /// **'Farq'**
  String get difference;

  /// No description provided for @confirmedAt.
  ///
  /// In uz, this message translates to:
  /// **'Tasdiqlangan: {date}'**
  String confirmedAt(String date);

  /// No description provided for @customer.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz'**
  String get customer;

  /// No description provided for @customerRegistered.
  ///
  /// In uz, this message translates to:
  /// **'Ilova foydalanuvchisi'**
  String get customerRegistered;

  /// No description provided for @customerWalkIn.
  ///
  /// In uz, this message translates to:
  /// **'Korxona mijozi'**
  String get customerWalkIn;

  /// No description provided for @customerBlocked.
  ///
  /// In uz, this message translates to:
  /// **'Bloklangan'**
  String get customerBlocked;

  /// No description provided for @callCustomer.
  ///
  /// In uz, this message translates to:
  /// **'Mijozga qoʻngʻiroq qilish'**
  String get callCustomer;

  /// No description provided for @items.
  ///
  /// In uz, this message translates to:
  /// **'Gilamlar va xizmatlar'**
  String get items;

  /// No description provided for @addItem.
  ///
  /// In uz, this message translates to:
  /// **'Qoʻshish'**
  String get addItem;

  /// No description provided for @itemAdded.
  ///
  /// In uz, this message translates to:
  /// **'Qoʻshildi'**
  String get itemAdded;

  /// No description provided for @measured.
  ///
  /// In uz, this message translates to:
  /// **'Oʻlchangan'**
  String get measured;

  /// No description provided for @notMeasured.
  ///
  /// In uz, this message translates to:
  /// **'Hali oʻlchanmagan'**
  String get notMeasured;

  /// No description provided for @measure.
  ///
  /// In uz, this message translates to:
  /// **'Oʻlchash'**
  String get measure;

  /// No description provided for @remeasure.
  ///
  /// In uz, this message translates to:
  /// **'Qayta oʻlchash'**
  String get remeasure;

  /// No description provided for @measureItem.
  ///
  /// In uz, this message translates to:
  /// **'Oʻlchov'**
  String get measureItem;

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

  /// No description provided for @quantity.
  ///
  /// In uz, this message translates to:
  /// **'Soni'**
  String get quantity;

  /// No description provided for @sideInvalid.
  ///
  /// In uz, this message translates to:
  /// **'Masalan: 3,5'**
  String get sideInvalid;

  /// No description provided for @quantityInvalid.
  ///
  /// In uz, this message translates to:
  /// **'Butun son kiriting.'**
  String get quantityInvalid;

  /// No description provided for @measurementServerNote.
  ///
  /// In uz, this message translates to:
  /// **'Maydon va summani server hisoblaydi.'**
  String get measurementServerNote;

  /// No description provided for @saveMeasurement.
  ///
  /// In uz, this message translates to:
  /// **'Oʻlchovni saqlash'**
  String get saveMeasurement;

  /// No description provided for @measurementSaved.
  ///
  /// In uz, this message translates to:
  /// **'Oʻlchov saqlandi'**
  String get measurementSaved;

  /// No description provided for @moneySection.
  ///
  /// In uz, this message translates to:
  /// **'Hisob-kitob'**
  String get moneySection;

  /// No description provided for @subtotal.
  ///
  /// In uz, this message translates to:
  /// **'Xizmatlar'**
  String get subtotal;

  /// No description provided for @extras.
  ///
  /// In uz, this message translates to:
  /// **'Qoʻshimcha xizmatlar'**
  String get extras;

  /// No description provided for @deliveryCharge.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketish / yetkazish'**
  String get deliveryCharge;

  /// No description provided for @discount.
  ///
  /// In uz, this message translates to:
  /// **'Chegirma'**
  String get discount;

  /// No description provided for @discountHint.
  ///
  /// In uz, this message translates to:
  /// **'Faqat yakuniy narxdan oldin.'**
  String get discountHint;

  /// No description provided for @discountFixed.
  ///
  /// In uz, this message translates to:
  /// **'Summa'**
  String get discountFixed;

  /// No description provided for @discountPercent.
  ///
  /// In uz, this message translates to:
  /// **'Foiz'**
  String get discountPercent;

  /// No description provided for @discountValue.
  ///
  /// In uz, this message translates to:
  /// **'Chegirma miqdori'**
  String get discountValue;

  /// No description provided for @removeDiscount.
  ///
  /// In uz, this message translates to:
  /// **'Chegirmani olib tashlash'**
  String get removeDiscount;

  /// No description provided for @minimumAdjustment.
  ///
  /// In uz, this message translates to:
  /// **'Minimal buyurtmagacha'**
  String get minimumAdjustment;

  /// No description provided for @payable.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlanishi kerak'**
  String get payable;

  /// No description provided for @paid.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlangan'**
  String get paid;

  /// No description provided for @remaining.
  ///
  /// In uz, this message translates to:
  /// **'Qoldiq'**
  String get remaining;

  /// No description provided for @credit.
  ///
  /// In uz, this message translates to:
  /// **'Ortiqcha toʻlov'**
  String get credit;

  /// No description provided for @creditHint.
  ///
  /// In uz, this message translates to:
  /// **'Ortiqcha toʻlovni «Qaytarish» orqali mijozga qaytaring; u boshqa buyurtmaga avtomatik oʻtkazilmaydi.'**
  String get creditHint;

  /// No description provided for @payments.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlovlar'**
  String get payments;

  /// No description provided for @details.
  ///
  /// In uz, this message translates to:
  /// **'Tafsilotlar'**
  String get details;

  /// No description provided for @pickupAddress.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketish manzili'**
  String get pickupAddress;

  /// No description provided for @deliveryAddress.
  ///
  /// In uz, this message translates to:
  /// **'Yetkazish manzili'**
  String get deliveryAddress;

  /// No description provided for @customerNote.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz izohi'**
  String get customerNote;

  /// No description provided for @internalNote.
  ///
  /// In uz, this message translates to:
  /// **'Ichki izoh'**
  String get internalNote;

  /// No description provided for @internalNoteHint.
  ///
  /// In uz, this message translates to:
  /// **'Faqat korxona xodimlari koʻradi.'**
  String get internalNoteHint;

  /// No description provided for @timeline.
  ///
  /// In uz, this message translates to:
  /// **'Tarix'**
  String get timeline;

  /// No description provided for @eventCreated.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma yaratildi'**
  String get eventCreated;

  /// No description provided for @eventFinalPriced.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx hisoblandi'**
  String get eventFinalPriced;

  /// No description provided for @eventFinalConfirmed.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx tasdiqlandi'**
  String get eventFinalConfirmed;

  /// No description provided for @eventFinalDeclined.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz yakuniy narxni rad etdi'**
  String get eventFinalDeclined;

  /// No description provided for @paymentAmountHint.
  ///
  /// In uz, this message translates to:
  /// **'Qoldiqdan oshmasligi kerak.'**
  String get paymentAmountHint;

  /// No description provided for @payFullRemaining.
  ///
  /// In uz, this message translates to:
  /// **'Butun qoldiqni kiritish'**
  String get payFullRemaining;

  /// No description provided for @paymentMethod.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov usuli'**
  String get paymentMethod;

  /// No description provided for @paymentReference.
  ///
  /// In uz, this message translates to:
  /// **'Chek / tranzaksiya raqami'**
  String get paymentReference;

  /// No description provided for @chooseCustomer.
  ///
  /// In uz, this message translates to:
  /// **'Mijozni tanlang'**
  String get chooseCustomer;

  /// No description provided for @noItemsYet.
  ///
  /// In uz, this message translates to:
  /// **'Hali gilam yoki xizmat qoʻshilmagan.'**
  String get noItemsYet;

  /// No description provided for @quoteOnCreate.
  ///
  /// In uz, this message translates to:
  /// **'Narx buyurtma yaratilganda server tomonidan hisoblanadi.'**
  String get quoteOnCreate;

  /// No description provided for @quoteUnavailable.
  ///
  /// In uz, this message translates to:
  /// **'Narxni hozir hisoblab boʻlmadi.'**
  String get quoteUnavailable;

  /// No description provided for @estimateHint.
  ///
  /// In uz, this message translates to:
  /// **'Taxminiy narx. Yakuniy narx oʻlchovdan keyin aniqlanadi.'**
  String get estimateHint;

  /// No description provided for @fulfilment.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketish va yetkazish'**
  String get fulfilment;

  /// No description provided for @addressRequired.
  ///
  /// In uz, this message translates to:
  /// **'Manzilni kiriting.'**
  String get addressRequired;

  /// No description provided for @createOrder.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma yaratish'**
  String get createOrder;

  /// No description provided for @orderCreated.
  ///
  /// In uz, this message translates to:
  /// **'{number} buyurtma yaratildi'**
  String orderCreated(String number);

  /// No description provided for @searchCustomersHint.
  ///
  /// In uz, this message translates to:
  /// **'Ism, telefon yoki pochta'**
  String get searchCustomersHint;

  /// No description provided for @filterAll.
  ///
  /// In uz, this message translates to:
  /// **'Hammasi'**
  String get filterAll;

  /// No description provided for @withBalance.
  ///
  /// In uz, this message translates to:
  /// **'Qarzdorlar'**
  String get withBalance;

  /// No description provided for @customersEmpty.
  ///
  /// In uz, this message translates to:
  /// **'Hozircha mijozlar yoʻq'**
  String get customersEmpty;

  /// No description provided for @customersNoMatch.
  ///
  /// In uz, this message translates to:
  /// **'Mos mijoz topilmadi'**
  String get customersNoMatch;

  /// No description provided for @ordersCount.
  ///
  /// In uz, this message translates to:
  /// **'{count} ta buyurtma'**
  String ordersCount(int count);

  /// No description provided for @debt.
  ///
  /// In uz, this message translates to:
  /// **'Qarz: {amount}'**
  String debt(String amount);

  /// No description provided for @debtLabel.
  ///
  /// In uz, this message translates to:
  /// **'Qarz'**
  String get debtLabel;

  /// No description provided for @blockCustomer.
  ///
  /// In uz, this message translates to:
  /// **'Mijozni bloklash'**
  String get blockCustomer;

  /// No description provided for @block.
  ///
  /// In uz, this message translates to:
  /// **'Bloklash'**
  String get block;

  /// No description provided for @unblock.
  ///
  /// In uz, this message translates to:
  /// **'Blokdan chiqarish'**
  String get unblock;

  /// No description provided for @blockedReason.
  ///
  /// In uz, this message translates to:
  /// **'Sabab: {reason}'**
  String blockedReason(String reason);

  /// No description provided for @customerBlockedDone.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz bloklandi'**
  String get customerBlockedDone;

  /// No description provided for @customerUnblocked.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz blokdan chiqarildi'**
  String get customerUnblocked;

  /// No description provided for @statistics.
  ///
  /// In uz, this message translates to:
  /// **'Statistika'**
  String get statistics;

  /// No description provided for @ordersTotal.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmalar'**
  String get ordersTotal;

  /// No description provided for @ordersBreakdown.
  ///
  /// In uz, this message translates to:
  /// **'Faol: {open} · yakunlangan: {done} · bekor: {closed}'**
  String ordersBreakdown(int open, int done, int closed);

  /// No description provided for @totalBilled.
  ///
  /// In uz, this message translates to:
  /// **'Jami hisoblangan'**
  String get totalBilled;

  /// No description provided for @totalPaid.
  ///
  /// In uz, this message translates to:
  /// **'Jami toʻlangan'**
  String get totalPaid;

  /// No description provided for @averageOrder.
  ///
  /// In uz, this message translates to:
  /// **'Oʻrtacha buyurtma'**
  String get averageOrder;

  /// No description provided for @orderHistory.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmalar tarixi'**
  String get orderHistory;

  /// No description provided for @paymentsEmpty.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlovlar yoʻq'**
  String get paymentsEmpty;

  /// No description provided for @editCustomer.
  ///
  /// In uz, this message translates to:
  /// **'Mijozni tahrirlash'**
  String get editCustomer;

  /// No description provided for @customerNotesHint.
  ///
  /// In uz, this message translates to:
  /// **'Faqat korxona koʻradi.'**
  String get customerNotesHint;

  /// No description provided for @journal.
  ///
  /// In uz, this message translates to:
  /// **'Jurnal'**
  String get journal;

  /// No description provided for @dueNow.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov kutilmoqda'**
  String get dueNow;

  /// No description provided for @allMethods.
  ///
  /// In uz, this message translates to:
  /// **'Barcha usullar'**
  String get allMethods;

  /// No description provided for @received.
  ///
  /// In uz, this message translates to:
  /// **'Qabul qilindi'**
  String get received;

  /// No description provided for @paymentsCount.
  ///
  /// In uz, this message translates to:
  /// **'{count} ta toʻlov'**
  String paymentsCount(int count);

  /// No description provided for @refunds.
  ///
  /// In uz, this message translates to:
  /// **'Qaytarilgan'**
  String get refunds;

  /// No description provided for @netReceived.
  ///
  /// In uz, this message translates to:
  /// **'Sof tushum'**
  String get netReceived;

  /// No description provided for @paymentNotCompleted.
  ///
  /// In uz, this message translates to:
  /// **'Yakunlanmagan toʻlov'**
  String get paymentNotCompleted;

  /// No description provided for @nothingDue.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov kutilayotgan buyurtma yoʻq'**
  String get nothingDue;

  /// No description provided for @servicesAndPrices.
  ///
  /// In uz, this message translates to:
  /// **'Xizmatlar va narxlar'**
  String get servicesAndPrices;

  /// No description provided for @servicesEmpty.
  ///
  /// In uz, this message translates to:
  /// **'Hozircha xizmatlar yoʻq'**
  String get servicesEmpty;

  /// No description provided for @newService.
  ///
  /// In uz, this message translates to:
  /// **'Yangi xizmat'**
  String get newService;

  /// No description provided for @editService.
  ///
  /// In uz, this message translates to:
  /// **'Xizmatni tahrirlash'**
  String get editService;

  /// No description provided for @service.
  ///
  /// In uz, this message translates to:
  /// **'Xizmat'**
  String get service;

  /// No description provided for @serviceName.
  ///
  /// In uz, this message translates to:
  /// **'Xizmat nomi'**
  String get serviceName;

  /// No description provided for @serviceKind.
  ///
  /// In uz, this message translates to:
  /// **'Xizmat turi'**
  String get serviceKind;

  /// No description provided for @pricingUnit.
  ///
  /// In uz, this message translates to:
  /// **'Narx birligi'**
  String get pricingUnit;

  /// No description provided for @kindUnitFixedHint.
  ///
  /// In uz, this message translates to:
  /// **'Tur va birlik yaratilgandan keyin oʻzgarmaydi.'**
  String get kindUnitFixedHint;

  /// No description provided for @startingPrice.
  ///
  /// In uz, this message translates to:
  /// **'Boshlangʻich narx'**
  String get startingPrice;

  /// No description provided for @noPrice.
  ///
  /// In uz, this message translates to:
  /// **'Narx belgilanmagan'**
  String get noPrice;

  /// No description provided for @currentPrice.
  ///
  /// In uz, this message translates to:
  /// **'Hozirgi narx'**
  String get currentPrice;

  /// No description provided for @newPrice.
  ///
  /// In uz, this message translates to:
  /// **'Yangi narx'**
  String get newPrice;

  /// No description provided for @newPriceHint.
  ///
  /// In uz, this message translates to:
  /// **'Yangi narx hoziroq kuchga kiradi. Mavjud buyurtmalar eski narxda qoladi.'**
  String get newPriceHint;

  /// No description provided for @priceChanged.
  ///
  /// In uz, this message translates to:
  /// **'Narx yangilandi'**
  String get priceChanged;

  /// No description provided for @priceHistory.
  ///
  /// In uz, this message translates to:
  /// **'Narxlar tarixi'**
  String get priceHistory;

  /// No description provided for @serviceActivated.
  ///
  /// In uz, this message translates to:
  /// **'Xizmat faollashtirildi'**
  String get serviceActivated;

  /// No description provided for @serviceDeactivated.
  ///
  /// In uz, this message translates to:
  /// **'Xizmat toʻxtatildi'**
  String get serviceDeactivated;

  /// No description provided for @employees.
  ///
  /// In uz, this message translates to:
  /// **'Xodimlar'**
  String get employees;

  /// No description provided for @employee.
  ///
  /// In uz, this message translates to:
  /// **'Xodim'**
  String get employee;

  /// No description provided for @employeesEmpty.
  ///
  /// In uz, this message translates to:
  /// **'Hozircha xodimlar yoʻq'**
  String get employeesEmpty;

  /// No description provided for @newEmployee.
  ///
  /// In uz, this message translates to:
  /// **'Yangi xodim'**
  String get newEmployee;

  /// No description provided for @position.
  ///
  /// In uz, this message translates to:
  /// **'Lavozim'**
  String get position;

  /// No description provided for @employeeSuspended.
  ///
  /// In uz, this message translates to:
  /// **'Kirish bloklangan'**
  String get employeeSuspended;

  /// No description provided for @employeeInactive.
  ///
  /// In uz, this message translates to:
  /// **'Faol emas'**
  String get employeeInactive;

  /// No description provided for @lastLogin.
  ///
  /// In uz, this message translates to:
  /// **'Oxirgi kirish'**
  String get lastLogin;

  /// No description provided for @permissions.
  ///
  /// In uz, this message translates to:
  /// **'Ruxsatlar'**
  String get permissions;

  /// No description provided for @noPermissionsGranted.
  ///
  /// In uz, this message translates to:
  /// **'Ruxsatlar berilmagan.'**
  String get noPermissionsGranted;

  /// No description provided for @permissionsDefaultNone.
  ///
  /// In uz, this message translates to:
  /// **'Standart holatda yangi xodimda hech qanday ruxsat yoʻq.'**
  String get permissionsDefaultNone;

  /// No description provided for @savePermissions.
  ///
  /// In uz, this message translates to:
  /// **'Ruxsatlarni saqlash'**
  String get savePermissions;

  /// No description provided for @permissionsSaved.
  ///
  /// In uz, this message translates to:
  /// **'Ruxsatlar saqlandi — keyingi soʻrovdan kuchga kiradi'**
  String get permissionsSaved;

  /// No description provided for @access.
  ///
  /// In uz, this message translates to:
  /// **'Kirish huquqi'**
  String get access;

  /// No description provided for @activateEmployee.
  ///
  /// In uz, this message translates to:
  /// **'Faollashtirish'**
  String get activateEmployee;

  /// No description provided for @deactivateEmployee.
  ///
  /// In uz, this message translates to:
  /// **'Ishdan vaqtincha chetlatish'**
  String get deactivateEmployee;

  /// No description provided for @deactivateEmployeeHint.
  ///
  /// In uz, this message translates to:
  /// **'Korxona maʼlumotlariga kira olmaydi.'**
  String get deactivateEmployeeHint;

  /// No description provided for @suspendEmployee.
  ///
  /// In uz, this message translates to:
  /// **'Kirishni bloklash'**
  String get suspendEmployee;

  /// No description provided for @suspendEmployeeHint.
  ///
  /// In uz, this message translates to:
  /// **'Barcha qurilmalardan darhol chiqariladi.'**
  String get suspendEmployeeHint;

  /// No description provided for @signOutEverywhere.
  ///
  /// In uz, this message translates to:
  /// **'Barcha qurilmalardan chiqarish'**
  String get signOutEverywhere;

  /// No description provided for @sessionsEnded.
  ///
  /// In uz, this message translates to:
  /// **'Sessiyalar yakunlandi'**
  String get sessionsEnded;

  /// No description provided for @resetPassword.
  ///
  /// In uz, this message translates to:
  /// **'Parolni tiklash'**
  String get resetPassword;

  /// No description provided for @resetPasswordHint.
  ///
  /// In uz, this message translates to:
  /// **'Xodim barcha qurilmalardan chiqariladi.'**
  String get resetPasswordHint;

  /// No description provided for @passwordReset.
  ///
  /// In uz, this message translates to:
  /// **'Parol yangilandi'**
  String get passwordReset;

  /// No description provided for @removeEmployee.
  ///
  /// In uz, this message translates to:
  /// **'Xodimni oʻchirish'**
  String get removeEmployee;

  /// No description provided for @removeEmployeeHint.
  ///
  /// In uz, this message translates to:
  /// **'Ish tarixi saqlanadi, kirish yopiladi.'**
  String get removeEmployeeHint;

  /// No description provided for @employeeRemoved.
  ///
  /// In uz, this message translates to:
  /// **'Xodim oʻchirildi'**
  String get employeeRemoved;

  /// No description provided for @factory.
  ///
  /// In uz, this message translates to:
  /// **'Korxona'**
  String get factory;

  /// No description provided for @factoryProfile.
  ///
  /// In uz, this message translates to:
  /// **'Korxona profili'**
  String get factoryProfile;

  /// No description provided for @displayName.
  ///
  /// In uz, this message translates to:
  /// **'Nomi'**
  String get displayName;

  /// No description provided for @settings.
  ///
  /// In uz, this message translates to:
  /// **'Sozlamalar'**
  String get settings;

  /// No description provided for @acceptsOrders.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma qabul qilish'**
  String get acceptsOrders;

  /// No description provided for @acceptsOrdersHint.
  ///
  /// In uz, this message translates to:
  /// **'Oʻchirilsa, ilovadan yangi buyurtma kelmaydi.'**
  String get acceptsOrdersHint;

  /// No description provided for @acceptsPickup.
  ///
  /// In uz, this message translates to:
  /// **'Olib ketish xizmati'**
  String get acceptsPickup;

  /// No description provided for @acceptsDelivery.
  ///
  /// In uz, this message translates to:
  /// **'Yetkazib berish xizmati'**
  String get acceptsDelivery;

  /// No description provided for @minimumOrder.
  ///
  /// In uz, this message translates to:
  /// **'Minimal buyurtma'**
  String get minimumOrder;

  /// No description provided for @workingHours.
  ///
  /// In uz, this message translates to:
  /// **'Ish vaqti'**
  String get workingHours;

  /// No description provided for @serviceDistricts.
  ///
  /// In uz, this message translates to:
  /// **'Xizmat koʻrsatadigan tumanlar'**
  String get serviceDistricts;

  /// No description provided for @serviceDistrictsHint.
  ///
  /// In uz, this message translates to:
  /// **'Gilamni olib keta oladigan tumanlaringizni belgilang. Mijozlar sizni faqat shu tumanlarda koʻradi.'**
  String get serviceDistrictsHint;

  /// No description provided for @serviceDistrictsNone.
  ///
  /// In uz, this message translates to:
  /// **'Tanlanmagan: mijozlar sizni tuman boʻyicha topa olmaydi'**
  String get serviceDistrictsNone;

  /// No description provided for @serviceDistrictsCount.
  ///
  /// In uz, this message translates to:
  /// **'Tanlangan: {count} ta'**
  String serviceDistrictsCount(int count);

  /// No description provided for @districtOpen.
  ///
  /// In uz, this message translates to:
  /// **'Mijozlarga ochiq'**
  String get districtOpen;

  /// No description provided for @districtNotOpen.
  ///
  /// In uz, this message translates to:
  /// **'Hali ochilmagan, oldindan tanlash mumkin'**
  String get districtNotOpen;

  /// No description provided for @selectAllDistricts.
  ///
  /// In uz, this message translates to:
  /// **'Hammasini tanlash'**
  String get selectAllDistricts;

  /// No description provided for @clearDistricts.
  ///
  /// In uz, this message translates to:
  /// **'Tanlovni olib tashlash'**
  String get clearDistricts;

  /// No description provided for @readOnlyHint.
  ///
  /// In uz, this message translates to:
  /// **'Koʻrish rejimi: oʻzgartirish uchun ruxsat kerak.'**
  String get readOnlyHint;

  /// No description provided for @open.
  ///
  /// In uz, this message translates to:
  /// **'Ochiq'**
  String get open;

  /// No description provided for @closed.
  ///
  /// In uz, this message translates to:
  /// **'Dam olish'**
  String get closed;

  /// No description provided for @opensAt.
  ///
  /// In uz, this message translates to:
  /// **'Ochiladi'**
  String get opensAt;

  /// No description provided for @closesAt.
  ///
  /// In uz, this message translates to:
  /// **'Yopiladi'**
  String get closesAt;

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

  /// No description provided for @ordersCreated.
  ///
  /// In uz, this message translates to:
  /// **'Yangi buyurtmalar'**
  String get ordersCreated;

  /// No description provided for @ordersCompleted.
  ///
  /// In uz, this message translates to:
  /// **'Yakunlangan'**
  String get ordersCompleted;

  /// No description provided for @ordersCancelled.
  ///
  /// In uz, this message translates to:
  /// **'Bekor qilingan'**
  String get ordersCancelled;

  /// No description provided for @billedValue.
  ///
  /// In uz, this message translates to:
  /// **'Yakunlanganlar summasi'**
  String get billedValue;

  /// No description provided for @expenses.
  ///
  /// In uz, this message translates to:
  /// **'Xarajatlar'**
  String get expenses;

  /// No description provided for @operatingResult.
  ///
  /// In uz, this message translates to:
  /// **'Natija'**
  String get operatingResult;

  /// No description provided for @operatingResultHint.
  ///
  /// In uz, this message translates to:
  /// **'Sof tushum − xarajatlar (buxgalteriya foydasi emas)'**
  String get operatingResultHint;

  /// No description provided for @activity.
  ///
  /// In uz, this message translates to:
  /// **'Faoliyat'**
  String get activity;

  /// No description provided for @fromCustomers.
  ///
  /// In uz, this message translates to:
  /// **'Mijozlardan'**
  String get fromCustomers;

  /// No description provided for @allEvents.
  ///
  /// In uz, this message translates to:
  /// **'Barchasi'**
  String get allEvents;

  /// No description provided for @activityEmpty.
  ///
  /// In uz, this message translates to:
  /// **'Hozircha voqealar yoʻq'**
  String get activityEmpty;

  /// No description provided for @activityNewAppOrder.
  ///
  /// In uz, this message translates to:
  /// **'Ilovadan yangi buyurtma'**
  String get activityNewAppOrder;

  /// No description provided for @activityFinalPriced.
  ///
  /// In uz, this message translates to:
  /// **'Yakuniy narx yuborildi: {amount}'**
  String activityFinalPriced(String amount);

  /// No description provided for @activityCustomerConfirmed.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz narxni tasdiqladi'**
  String get activityCustomerConfirmed;

  /// No description provided for @activityCustomerDeclined.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz narxni rad etdi'**
  String get activityCustomerDeclined;

  /// No description provided for @activityCustomerCancelled.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz buyurtmani bekor qildi'**
  String get activityCustomerCancelled;

  /// No description provided for @work.
  ///
  /// In uz, this message translates to:
  /// **'Ish'**
  String get work;

  /// No description provided for @account.
  ///
  /// In uz, this message translates to:
  /// **'Hisob'**
  String get account;

  /// No description provided for @language.
  ///
  /// In uz, this message translates to:
  /// **'Til'**
  String get language;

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

  /// No description provided for @confirmPassword.
  ///
  /// In uz, this message translates to:
  /// **'Parolni takrorlang'**
  String get confirmPassword;

  /// No description provided for @passwordRules.
  ///
  /// In uz, this message translates to:
  /// **'8–72 belgi, harf va raqam bilan.'**
  String get passwordRules;

  /// No description provided for @passwordsDoNotMatch.
  ///
  /// In uz, this message translates to:
  /// **'Parollar mos emas.'**
  String get passwordsDoNotMatch;

  /// No description provided for @passwordChanged.
  ///
  /// In uz, this message translates to:
  /// **'Parol oʻzgartirildi'**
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

  /// No description provided for @permFactoryView.
  ///
  /// In uz, this message translates to:
  /// **'Korxona profilini koʻrish'**
  String get permFactoryView;

  /// No description provided for @permFactoryManage.
  ///
  /// In uz, this message translates to:
  /// **'Korxona profilini oʻzgartirish'**
  String get permFactoryManage;

  /// No description provided for @permEmployeesView.
  ///
  /// In uz, this message translates to:
  /// **'Xodimlarni koʻrish'**
  String get permEmployeesView;

  /// No description provided for @permEmployeesCreate.
  ///
  /// In uz, this message translates to:
  /// **'Xodim qoʻshish'**
  String get permEmployeesCreate;

  /// No description provided for @permEmployeesUpdate.
  ///
  /// In uz, this message translates to:
  /// **'Xodimlarni boshqarish'**
  String get permEmployeesUpdate;

  /// No description provided for @permEmployeesDelete.
  ///
  /// In uz, this message translates to:
  /// **'Xodimlarni oʻchirish'**
  String get permEmployeesDelete;

  /// No description provided for @permCustomersView.
  ///
  /// In uz, this message translates to:
  /// **'Mijozlarni koʻrish'**
  String get permCustomersView;

  /// No description provided for @permCustomersCreate.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz qoʻshish'**
  String get permCustomersCreate;

  /// No description provided for @permCustomersUpdate.
  ///
  /// In uz, this message translates to:
  /// **'Mijozlarni oʻzgartirish va bloklash'**
  String get permCustomersUpdate;

  /// No description provided for @permOrdersView.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmalarni koʻrish'**
  String get permOrdersView;

  /// No description provided for @permOrdersCreate.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma yaratish'**
  String get permOrdersCreate;

  /// No description provided for @permOrdersUpdate.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmalarni tahrirlash'**
  String get permOrdersUpdate;

  /// No description provided for @permOrdersMeasure.
  ///
  /// In uz, this message translates to:
  /// **'Oʻlchash va yakuniy narx'**
  String get permOrdersMeasure;

  /// No description provided for @permOrdersStatusUpdate.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma holatini oʻzgartirish'**
  String get permOrdersStatusUpdate;

  /// No description provided for @permPaymentsView.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlovlarni koʻrish'**
  String get permPaymentsView;

  /// No description provided for @permPaymentsCreate.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov qabul qilish'**
  String get permPaymentsCreate;

  /// No description provided for @permExpensesView.
  ///
  /// In uz, this message translates to:
  /// **'Xarajatlarni koʻrish'**
  String get permExpensesView;

  /// No description provided for @permExpensesCreate.
  ///
  /// In uz, this message translates to:
  /// **'Xarajat qoʻshish'**
  String get permExpensesCreate;

  /// No description provided for @permExpensesUpdate.
  ///
  /// In uz, this message translates to:
  /// **'Xarajatlarni oʻzgartirish'**
  String get permExpensesUpdate;

  /// No description provided for @permExpensesDelete.
  ///
  /// In uz, this message translates to:
  /// **'Xarajatlarni oʻchirish'**
  String get permExpensesDelete;

  /// No description provided for @permPricingView.
  ///
  /// In uz, this message translates to:
  /// **'Narxlarni koʻrish'**
  String get permPricingView;

  /// No description provided for @permPricingManage.
  ///
  /// In uz, this message translates to:
  /// **'Narx va chegirmalarni boshqarish'**
  String get permPricingManage;

  /// No description provided for @permServicesView.
  ///
  /// In uz, this message translates to:
  /// **'Xizmatlarni koʻrish'**
  String get permServicesView;

  /// No description provided for @permServicesManage.
  ///
  /// In uz, this message translates to:
  /// **'Xizmatlarni boshqarish'**
  String get permServicesManage;

  /// No description provided for @permReportsView.
  ///
  /// In uz, this message translates to:
  /// **'Hisobotlar'**
  String get permReportsView;

  /// No description provided for @permAnalyticsView.
  ///
  /// In uz, this message translates to:
  /// **'Tahlil'**
  String get permAnalyticsView;

  /// No description provided for @permPromotionsView.
  ///
  /// In uz, this message translates to:
  /// **'Aksiyalarni koʻrish'**
  String get permPromotionsView;

  /// No description provided for @permPromotionsManage.
  ///
  /// In uz, this message translates to:
  /// **'Aksiyalarni boshqarish'**
  String get permPromotionsManage;

  /// No description provided for @permSubscriptionView.
  ///
  /// In uz, this message translates to:
  /// **'Obunani koʻrish'**
  String get permSubscriptionView;

  /// No description provided for @permSubscriptionManage.
  ///
  /// In uz, this message translates to:
  /// **'Obunani boshqarish'**
  String get permSubscriptionManage;

  /// No description provided for @permSettingsView.
  ///
  /// In uz, this message translates to:
  /// **'Sozlamalarni koʻrish'**
  String get permSettingsView;

  /// No description provided for @permSettingsManage.
  ///
  /// In uz, this message translates to:
  /// **'Sozlamalarni oʻzgartirish'**
  String get permSettingsManage;

  /// No description provided for @permAuditLogView.
  ///
  /// In uz, this message translates to:
  /// **'Oʻzgarishlar jurnali'**
  String get permAuditLogView;

  /// No description provided for @permGroupAnalytics.
  ///
  /// In uz, this message translates to:
  /// **'Tahlil'**
  String get permGroupAnalytics;

  /// No description provided for @permGroupAuditLog.
  ///
  /// In uz, this message translates to:
  /// **'Jurnal'**
  String get permGroupAuditLog;

  /// No description provided for @permGroupCustomers.
  ///
  /// In uz, this message translates to:
  /// **'Mijozlar'**
  String get permGroupCustomers;

  /// No description provided for @permGroupEmployees.
  ///
  /// In uz, this message translates to:
  /// **'Xodimlar'**
  String get permGroupEmployees;

  /// No description provided for @permGroupExpenses.
  ///
  /// In uz, this message translates to:
  /// **'Xarajatlar'**
  String get permGroupExpenses;

  /// No description provided for @permGroupFactory.
  ///
  /// In uz, this message translates to:
  /// **'Korxona'**
  String get permGroupFactory;

  /// No description provided for @permGroupOrders.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmalar'**
  String get permGroupOrders;

  /// No description provided for @permGroupPayments.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlovlar'**
  String get permGroupPayments;

  /// No description provided for @permGroupPricing.
  ///
  /// In uz, this message translates to:
  /// **'Narxlar'**
  String get permGroupPricing;

  /// No description provided for @permGroupPromotions.
  ///
  /// In uz, this message translates to:
  /// **'Aksiyalar'**
  String get permGroupPromotions;

  /// No description provided for @permGroupReports.
  ///
  /// In uz, this message translates to:
  /// **'Hisobotlar'**
  String get permGroupReports;

  /// No description provided for @permGroupServices.
  ///
  /// In uz, this message translates to:
  /// **'Xizmatlar'**
  String get permGroupServices;

  /// No description provided for @permGroupSettings.
  ///
  /// In uz, this message translates to:
  /// **'Sozlamalar'**
  String get permGroupSettings;

  /// No description provided for @permGroupSubscription.
  ///
  /// In uz, this message translates to:
  /// **'Obuna'**
  String get permGroupSubscription;

  /// No description provided for @periodWeek.
  ///
  /// In uz, this message translates to:
  /// **'Hafta'**
  String get periodWeek;

  /// No description provided for @periodMonth.
  ///
  /// In uz, this message translates to:
  /// **'Oy'**
  String get periodMonth;

  /// No description provided for @periodQuarter.
  ///
  /// In uz, this message translates to:
  /// **'Chorak'**
  String get periodQuarter;

  /// No description provided for @periodYear.
  ///
  /// In uz, this message translates to:
  /// **'Yil'**
  String get periodYear;

  /// No description provided for @periodCustom.
  ///
  /// In uz, this message translates to:
  /// **'Boshqa'**
  String get periodCustom;

  /// No description provided for @previousPeriod.
  ///
  /// In uz, this message translates to:
  /// **'Oldingi davr'**
  String get previousPeriod;

  /// No description provided for @nextPeriod.
  ///
  /// In uz, this message translates to:
  /// **'Keyingi davr'**
  String get nextPeriod;

  /// No description provided for @quarterLabel.
  ///
  /// In uz, this message translates to:
  /// **'{quarter}-chorak, {year}'**
  String quarterLabel(String quarter, String year);

  /// No description provided for @byPaymentMethod.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov usullari boʻyicha'**
  String get byPaymentMethod;

  /// No description provided for @collectedAndRefunded.
  ///
  /// In uz, this message translates to:
  /// **'Qabul: {collected} · Qaytarildi: {refunded}'**
  String collectedAndRefunded(String collected, String refunded);

  /// No description provided for @expensesByCategory.
  ///
  /// In uz, this message translates to:
  /// **'Xarajatlar turlari boʻyicha'**
  String get expensesByCategory;

  /// No description provided for @noExpensesInPeriod.
  ///
  /// In uz, this message translates to:
  /// **'Bu davrda xarajat yoʻq'**
  String get noExpensesInPeriod;

  /// No description provided for @entriesCount.
  ///
  /// In uz, this message translates to:
  /// **'{count} ta yozuv'**
  String entriesCount(int count);

  /// No description provided for @pointInTime.
  ///
  /// In uz, this message translates to:
  /// **'hozirgi holat'**
  String get pointInTime;

  /// No description provided for @creditsToRefund.
  ///
  /// In uz, this message translates to:
  /// **'Qaytarilishi kerak'**
  String get creditsToRefund;

  /// No description provided for @showOrders.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtmalarni koʻrish'**
  String get showOrders;

  /// No description provided for @categoryElectricity.
  ///
  /// In uz, this message translates to:
  /// **'Elektr energiyasi'**
  String get categoryElectricity;

  /// No description provided for @categoryWater.
  ///
  /// In uz, this message translates to:
  /// **'Suv'**
  String get categoryWater;

  /// No description provided for @categoryGas.
  ///
  /// In uz, this message translates to:
  /// **'Gaz'**
  String get categoryGas;

  /// No description provided for @categoryRent.
  ///
  /// In uz, this message translates to:
  /// **'Ijara'**
  String get categoryRent;

  /// No description provided for @categorySalary.
  ///
  /// In uz, this message translates to:
  /// **'Ish haqi'**
  String get categorySalary;

  /// No description provided for @categoryDetergent.
  ///
  /// In uz, this message translates to:
  /// **'Yuvish vositalari'**
  String get categoryDetergent;

  /// No description provided for @categoryTransport.
  ///
  /// In uz, this message translates to:
  /// **'Transport'**
  String get categoryTransport;

  /// No description provided for @categoryEquipmentRepair.
  ///
  /// In uz, this message translates to:
  /// **'Uskuna taʼmiri'**
  String get categoryEquipmentRepair;

  /// No description provided for @categoryAdvertising.
  ///
  /// In uz, this message translates to:
  /// **'Reklama'**
  String get categoryAdvertising;

  /// No description provided for @categoryOther.
  ///
  /// In uz, this message translates to:
  /// **'Boshqa'**
  String get categoryOther;

  /// No description provided for @refund.
  ///
  /// In uz, this message translates to:
  /// **'Qaytarish'**
  String get refund;

  /// No description provided for @refundableAmount.
  ///
  /// In uz, this message translates to:
  /// **'Qaytarish mumkin: {amount}'**
  String refundableAmount(String amount);

  /// No description provided for @refundAmountHint.
  ///
  /// In uz, this message translates to:
  /// **'Mijozga qaytariladigan summa. Ortiqcha toʻlovdan oshmasligi kerak.'**
  String get refundAmountHint;

  /// No description provided for @refundMethod.
  ///
  /// In uz, this message translates to:
  /// **'Qaytarish usuli'**
  String get refundMethod;

  /// No description provided for @notes.
  ///
  /// In uz, this message translates to:
  /// **'Izoh'**
  String get notes;

  /// No description provided for @refundConfirmTitle.
  ///
  /// In uz, this message translates to:
  /// **'Pulni qaytarasizmi?'**
  String get refundConfirmTitle;

  /// No description provided for @refundConfirmMessage.
  ///
  /// In uz, this message translates to:
  /// **'Mijozga {amount} ({method}) qaytariladi. Bu yozuv oʻchirilmaydi.'**
  String refundConfirmMessage(String amount, String method);

  /// No description provided for @refundRecorded.
  ///
  /// In uz, this message translates to:
  /// **'Qaytarish qayd etildi'**
  String get refundRecorded;

  /// No description provided for @errorNoCredit.
  ///
  /// In uz, this message translates to:
  /// **'Bu buyurtmada qaytariladigan ortiqcha toʻlov yoʻq.'**
  String get errorNoCredit;

  /// No description provided for @errorRefundExceedsCredit.
  ///
  /// In uz, this message translates to:
  /// **'Summa ortiqcha toʻlovdan katta.'**
  String get errorRefundExceedsCredit;

  /// No description provided for @addExpense.
  ///
  /// In uz, this message translates to:
  /// **'Xarajat qoʻshish'**
  String get addExpense;

  /// No description provided for @editExpense.
  ///
  /// In uz, this message translates to:
  /// **'Xarajatni tahrirlash'**
  String get editExpense;

  /// No description provided for @expense.
  ///
  /// In uz, this message translates to:
  /// **'Xarajat'**
  String get expense;

  /// No description provided for @allCategories.
  ///
  /// In uz, this message translates to:
  /// **'Barcha turlar'**
  String get allCategories;

  /// No description provided for @expensesTotal.
  ///
  /// In uz, this message translates to:
  /// **'Jami xarajatlar'**
  String get expensesTotal;

  /// No description provided for @expensesEmpty.
  ///
  /// In uz, this message translates to:
  /// **'Bu davrda xarajatlar yoʻq'**
  String get expensesEmpty;

  /// No description provided for @receipt.
  ///
  /// In uz, this message translates to:
  /// **'Chek'**
  String get receipt;

  /// No description provided for @noReceipt.
  ///
  /// In uz, this message translates to:
  /// **'Chek biriktirilmagan'**
  String get noReceipt;

  /// No description provided for @receiptUnavailable.
  ///
  /// In uz, this message translates to:
  /// **'Chekni yuklab boʻlmadi'**
  String get receiptUnavailable;

  /// No description provided for @addReceipt.
  ///
  /// In uz, this message translates to:
  /// **'Chek biriktirish'**
  String get addReceipt;

  /// No description provided for @replaceReceipt.
  ///
  /// In uz, this message translates to:
  /// **'Chekni almashtirish'**
  String get replaceReceipt;

  /// No description provided for @removeReceipt.
  ///
  /// In uz, this message translates to:
  /// **'Chekni olib tashlash'**
  String get removeReceipt;

  /// No description provided for @receiptHint.
  ///
  /// In uz, this message translates to:
  /// **'Rasm (JPG, PNG, WEBP), 5 MB gacha'**
  String get receiptHint;

  /// No description provided for @receiptSaved.
  ///
  /// In uz, this message translates to:
  /// **'Chek saqlandi'**
  String get receiptSaved;

  /// No description provided for @receiptRemoved.
  ///
  /// In uz, this message translates to:
  /// **'Chek olib tashlandi'**
  String get receiptRemoved;

  /// No description provided for @takePhoto.
  ///
  /// In uz, this message translates to:
  /// **'Suratga olish'**
  String get takePhoto;

  /// No description provided for @chooseFromGallery.
  ///
  /// In uz, this message translates to:
  /// **'Galereyadan tanlash'**
  String get chooseFromGallery;

  /// No description provided for @category.
  ///
  /// In uz, this message translates to:
  /// **'Turi'**
  String get category;

  /// No description provided for @chooseCategory.
  ///
  /// In uz, this message translates to:
  /// **'Xarajat turini tanlang'**
  String get chooseCategory;

  /// No description provided for @expenseDate.
  ///
  /// In uz, this message translates to:
  /// **'Sana'**
  String get expenseDate;

  /// No description provided for @expenseRecorded.
  ///
  /// In uz, this message translates to:
  /// **'Xarajat qoʻshildi'**
  String get expenseRecorded;

  /// No description provided for @expenseDeleted.
  ///
  /// In uz, this message translates to:
  /// **'Xarajat oʻchirildi'**
  String get expenseDeleted;

  /// No description provided for @deleteExpenseTitle.
  ///
  /// In uz, this message translates to:
  /// **'Xarajatni oʻchirasizmi?'**
  String get deleteExpenseTitle;

  /// No description provided for @deleteExpenseMessage.
  ///
  /// In uz, this message translates to:
  /// **'Xarajat hisobotlardan chiqariladi, lekin tarixda saqlanadi.'**
  String get deleteExpenseMessage;

  /// No description provided for @recordedBy.
  ///
  /// In uz, this message translates to:
  /// **'Kiritdi'**
  String get recordedBy;

  /// No description provided for @editedBy.
  ///
  /// In uz, this message translates to:
  /// **'Tahrirladi'**
  String get editedBy;

  /// No description provided for @analytics.
  ///
  /// In uz, this message translates to:
  /// **'Tahlil'**
  String get analytics;

  /// No description provided for @trend.
  ///
  /// In uz, this message translates to:
  /// **'Dinamika'**
  String get trend;

  /// No description provided for @noMoneyInPeriod.
  ///
  /// In uz, this message translates to:
  /// **'Bu davrda tushum va xarajat yoʻq'**
  String get noMoneyInPeriod;

  /// No description provided for @servicesAnalytics.
  ///
  /// In uz, this message translates to:
  /// **'Xizmatlar'**
  String get servicesAnalytics;

  /// No description provided for @customersAnalytics.
  ///
  /// In uz, this message translates to:
  /// **'Mijozlar'**
  String get customersAnalytics;

  /// No description provided for @noCompletedOrders.
  ///
  /// In uz, this message translates to:
  /// **'Bu davrda yakunlangan buyurtmalar yoʻq'**
  String get noCompletedOrders;

  /// No description provided for @itemsCount.
  ///
  /// In uz, this message translates to:
  /// **'{count} ta pozitsiya'**
  String itemsCount(int count);

  /// No description provided for @piecesCount.
  ///
  /// In uz, this message translates to:
  /// **'{quantity} dona'**
  String piecesCount(String quantity);

  /// No description provided for @timesCount.
  ///
  /// In uz, this message translates to:
  /// **'{quantity} marta'**
  String timesCount(String quantity);

  /// No description provided for @percent.
  ///
  /// In uz, this message translates to:
  /// **'{value} %'**
  String percent(String value);

  /// No description provided for @servicesTotal.
  ///
  /// In uz, this message translates to:
  /// **'Xizmatlar jami'**
  String get servicesTotal;

  /// No description provided for @orderAdjustments.
  ///
  /// In uz, this message translates to:
  /// **'Buyurtma tuzatishlari'**
  String get orderAdjustments;

  /// No description provided for @orderAdjustmentsHint.
  ///
  /// In uz, this message translates to:
  /// **'Minimal buyurtma qoʻshimchasi − chegirmalar'**
  String get orderAdjustmentsHint;

  /// No description provided for @activeCustomers.
  ///
  /// In uz, this message translates to:
  /// **'Faol mijozlar'**
  String get activeCustomers;

  /// No description provided for @activeCustomersHint.
  ///
  /// In uz, this message translates to:
  /// **'Shu davrda buyurtma berganlar'**
  String get activeCustomersHint;

  /// No description provided for @newCustomers.
  ///
  /// In uz, this message translates to:
  /// **'Yangi mijozlar'**
  String get newCustomers;

  /// No description provided for @returningCustomers.
  ///
  /// In uz, this message translates to:
  /// **'Qaytgan mijozlar'**
  String get returningCustomers;

  /// No description provided for @customersWithBalance.
  ///
  /// In uz, this message translates to:
  /// **'Qarzdor mijozlar'**
  String get customersWithBalance;

  /// No description provided for @topCustomers.
  ///
  /// In uz, this message translates to:
  /// **'Eng yirik mijozlar'**
  String get topCustomers;

  /// No description provided for @subscription.
  ///
  /// In uz, this message translates to:
  /// **'Obuna'**
  String get subscription;

  /// No description provided for @subscriptionPlan.
  ///
  /// In uz, this message translates to:
  /// **'Tarif'**
  String get subscriptionPlan;

  /// No description provided for @subStateTrialing.
  ///
  /// In uz, this message translates to:
  /// **'Sinov davri'**
  String get subStateTrialing;

  /// No description provided for @subStateActive.
  ///
  /// In uz, this message translates to:
  /// **'Faol'**
  String get subStateActive;

  /// No description provided for @subStatePastDue.
  ///
  /// In uz, this message translates to:
  /// **'Toʻlov kutilmoqda'**
  String get subStatePastDue;

  /// No description provided for @subStateExpired.
  ///
  /// In uz, this message translates to:
  /// **'Muddati tugagan'**
  String get subStateExpired;

  /// No description provided for @subStateCancelled.
  ///
  /// In uz, this message translates to:
  /// **'Bekor qilingan'**
  String get subStateCancelled;

  /// No description provided for @subStateNone.
  ///
  /// In uz, this message translates to:
  /// **'Obuna yoʻq'**
  String get subStateNone;

  /// No description provided for @trialUntil.
  ///
  /// In uz, this message translates to:
  /// **'Sinov davri {date} gacha'**
  String trialUntil(String date);

  /// No description provided for @paidUntil.
  ///
  /// In uz, this message translates to:
  /// **'{date} gacha toʻlangan'**
  String paidUntil(String date);

  /// No description provided for @endsOn.
  ///
  /// In uz, this message translates to:
  /// **'{date} da tugaydi'**
  String endsOn(String date);

  /// No description provided for @renewBefore.
  ///
  /// In uz, this message translates to:
  /// **'{date} gacha yangilang, keyin ilova faqat koʻrish rejimiga oʻtadi.'**
  String renewBefore(String date);

  /// No description provided for @readOnlyBanner.
  ///
  /// In uz, this message translates to:
  /// **'Obuna tugagan: maʼlumotlarni koʻrish mumkin, oʻzgartirib boʻlmaydi.'**
  String get readOnlyBanner;

  /// No description provided for @pastDueBanner.
  ///
  /// In uz, this message translates to:
  /// **'Obuna toʻlovi kutilmoqda: {date} gacha yangilang.'**
  String pastDueBanner(String date);

  /// No description provided for @renewalNote.
  ///
  /// In uz, this message translates to:
  /// **'Obunani yangilash yoki tarifni oʻzgartirish uchun platforma maʼmuriyatiga murojaat qiling. Ilova ichida toʻlov yoʻq.'**
  String get renewalNote;

  /// No description provided for @planIncludes.
  ///
  /// In uz, this message translates to:
  /// **'Tarifga kiradi'**
  String get planIncludes;

  /// No description provided for @featureAnalytics.
  ///
  /// In uz, this message translates to:
  /// **'Tahlil'**
  String get featureAnalytics;

  /// No description provided for @featureExports.
  ///
  /// In uz, this message translates to:
  /// **'Excelga yuklash'**
  String get featureExports;

  /// No description provided for @featureAdvancedReports.
  ///
  /// In uz, this message translates to:
  /// **'Kengaytirilgan hisobotlar (chorak, yil)'**
  String get featureAdvancedReports;

  /// No description provided for @employeesUsage.
  ///
  /// In uz, this message translates to:
  /// **'Xodimlar: {count} / {total}'**
  String employeesUsage(int count, int total);

  /// No description provided for @employeesUnlimited.
  ///
  /// In uz, this message translates to:
  /// **'Xodimlar: {count} (cheklovsiz)'**
  String employeesUnlimited(int count);

  /// No description provided for @subscriptionPayments.
  ///
  /// In uz, this message translates to:
  /// **'Obuna toʻlovlari'**
  String get subscriptionPayments;

  /// No description provided for @noSubscriptionPayments.
  ///
  /// In uz, this message translates to:
  /// **'Hali toʻlov yoʻq'**
  String get noSubscriptionPayments;

  /// No description provided for @pricePerMonth.
  ///
  /// In uz, this message translates to:
  /// **'{price} / oy'**
  String pricePerMonth(String price);

  /// No description provided for @pricePerYear.
  ///
  /// In uz, this message translates to:
  /// **'{price} / yil'**
  String pricePerYear(String price);

  /// No description provided for @featureUnavailable.
  ///
  /// In uz, this message translates to:
  /// **'Tarifingizga kirmaydi'**
  String get featureUnavailable;

  /// No description provided for @featureUnavailableAnalytics.
  ///
  /// In uz, this message translates to:
  /// **'Tahlil boʻlimi joriy tarifda yoʻq. Tarifni oʻzgartirish uchun platformaga murojaat qiling.'**
  String get featureUnavailableAnalytics;

  /// No description provided for @featureUnavailableAdvanced.
  ///
  /// In uz, this message translates to:
  /// **'Chorak, yil va 31 kundan uzun davrlar kengaytirilgan hisobotlar bilan ochiladi.'**
  String get featureUnavailableAdvanced;

  /// No description provided for @featureUnavailableExports.
  ///
  /// In uz, this message translates to:
  /// **'Excelga yuklash joriy tarifda yoʻq.'**
  String get featureUnavailableExports;

  /// No description provided for @errorReadOnly.
  ///
  /// In uz, this message translates to:
  /// **'Obuna faol emas: oʻzgartirib boʻlmaydi. Obuna uchun platformaga murojaat qiling.'**
  String get errorReadOnly;

  /// No description provided for @noSubscriptionBanner.
  ///
  /// In uz, this message translates to:
  /// **'Obuna yoʻq: maʼlumotlarni koʻrish mumkin, oʻzgartirib boʻlmaydi.'**
  String get noSubscriptionBanner;

  /// No description provided for @errorPlanLimit.
  ///
  /// In uz, this message translates to:
  /// **'Tarif boʻyicha xodimlar chegarasiga yetildi ({total}).'**
  String errorPlanLimit(int total);

  /// No description provided for @shareExcel.
  ///
  /// In uz, this message translates to:
  /// **'Excel faylini ulashish'**
  String get shareExcel;

  /// No description provided for @activityHint.
  ///
  /// In uz, this message translates to:
  /// **'Bu yerda buyurtmalar tarixidagi voqealar koʻrinadi.'**
  String get activityHint;

  /// No description provided for @notifications.
  ///
  /// In uz, this message translates to:
  /// **'Bildirishnomalar'**
  String get notifications;

  /// No description provided for @notificationsEmpty.
  ///
  /// In uz, this message translates to:
  /// **'Hozircha bildirishnomalar yoʻq'**
  String get notificationsEmpty;

  /// No description provided for @notificationsHint.
  ///
  /// In uz, this message translates to:
  /// **'Mijoz ilovasidan yangi buyurtmalar va mijozlarning javoblari shu yerda koʻrinadi.'**
  String get notificationsHint;

  /// No description provided for @notificationsMarkAllRead.
  ///
  /// In uz, this message translates to:
  /// **'Hammasini oʻqilgan deb belgilash'**
  String get notificationsMarkAllRead;

  /// No description provided for @unreadLabel.
  ///
  /// In uz, this message translates to:
  /// **'Yangi'**
  String get unreadLabel;

  /// No description provided for @notifUnknown.
  ///
  /// In uz, this message translates to:
  /// **'Yangi xabar'**
  String get notifUnknown;

  /// No description provided for @notifSubscriptionExpiring.
  ///
  /// In uz, this message translates to:
  /// **'Obuna {days} kundan keyin tugaydi ({date})'**
  String notifSubscriptionExpiring(int days, String date);

  /// No description provided for @notifSubscriptionExpired.
  ///
  /// In uz, this message translates to:
  /// **'Obuna muddati tugadi: faqat koʻrish rejimi'**
  String get notifSubscriptionExpired;

  /// No description provided for @notifSubscriptionPaid.
  ///
  /// In uz, this message translates to:
  /// **'Obuna toʻlovi qayd etildi: {amount}, {date} gacha'**
  String notifSubscriptionPaid(String amount, String date);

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
