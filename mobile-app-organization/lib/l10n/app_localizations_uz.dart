// ignore: unused_import
import 'package:intl/intl.dart' as intl;

import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Uzbek (`uz`).
class AppLocalizationsUz extends AppLocalizations {
  AppLocalizationsUz([String locale = 'uz']) : super(locale);

  @override
  String get appName => 'Gilam korxona';

  @override
  String get devBadge => 'DEV';

  @override
  String get configErrorTitle => 'Ilova sozlamalari notoʻgʻri';

  @override
  String get loading => 'Yuklanmoqda…';

  @override
  String get retry => 'Qayta urinib koʻrish';

  @override
  String get save => 'Saqlash';

  @override
  String get saved => 'Saqlandi';

  @override
  String get back => 'Orqaga';

  @override
  String get edit => 'Tahrirlash';

  @override
  String get delete => 'Oʻchirish';

  @override
  String get clear => 'Tozalash';

  @override
  String get seeAll => 'Barchasi';

  @override
  String get loadMore => 'Yana yuklash';

  @override
  String get optional => 'Ixtiyoriy';

  @override
  String get none => 'Yoʻq';

  @override
  String get never => 'Hech qachon';

  @override
  String get copied => 'Nusxa olindi';

  @override
  String get requiredField => 'Toʻldirish shart.';

  @override
  String get currency => 'soʻm';

  @override
  String money(String amount) {
    return '$amount soʻm';
  }

  @override
  String perSqm(String price) {
    return '$price / m²';
  }

  @override
  String perPiece(String price) {
    return '$price / dona';
  }

  @override
  String get unitSqm => 'm²';

  @override
  String get unitPiece => 'dona';

  @override
  String get unitMetre => 'm';

  @override
  String get unitFixed => 'Qatʼiy narx';

  @override
  String get amount => 'Summa';

  @override
  String get amountInvalid => 'Butun soʻmda summa kiriting.';

  @override
  String get price => 'Narx';

  @override
  String get description => 'Tavsif';

  @override
  String get email => 'Elektron pochta';

  @override
  String get emailInvalid => 'Elektron pochta notoʻgʻri.';

  @override
  String get phone => 'Telefon raqam';

  @override
  String get phoneHint => 'XX XXX XX XX';

  @override
  String get phoneInvalid => 'Raqamni toʻliq kiriting: +998 XX XXX XX XX';

  @override
  String get address => 'Manzil';

  @override
  String get fullName => 'Ism va familiya';

  @override
  String get firstName => 'Ism';

  @override
  String get lastName => 'Familiya';

  @override
  String get nameTooShort => 'Kamida 2 ta harf.';

  @override
  String get reason => 'Sabab';

  @override
  String get today => 'Bugun';

  @override
  String get last7Days => '7 kun';

  @override
  String get last30Days => '30 kun';

  @override
  String get allTime => 'Hammasi';

  @override
  String get active => 'Faol';

  @override
  String get inactive => 'Faol emas';

  @override
  String get activate => 'Faollashtirish';

  @override
  String get deactivate => 'Toʻxtatish';

  @override
  String get current => 'hozirgi';

  @override
  String get offlineBanner =>
      'Internet yoʻq — maʼlumotlar yangilanmagan boʻlishi mumkin. Amallar internet qaytganda ishlaydi.';

  @override
  String get errorNetwork => 'Internet aloqasi mavjud emas.';

  @override
  String get errorTimeout => 'Server javob bermadi. Qayta urinib koʻring.';

  @override
  String get errorServer => 'Serverda xatolik. Keyinroq urinib koʻring.';

  @override
  String get errorForbidden => 'Bu amal uchun ruxsatingiz yoʻq.';

  @override
  String get errorNotFound => 'Maʼlumot topilmadi.';

  @override
  String get errorValidation => 'Maʼlumotlarni tekshiring.';

  @override
  String get errorRule => 'Amalni bajarib boʻlmadi.';

  @override
  String get errorRateLimited => 'Juda koʻp urinish. Biroz kuting.';

  @override
  String get errorUnknown => 'Nimadir xato ketdi.';

  @override
  String get errorCustomerBlocked => 'Bu mijoz bloklangan — yangi buyurtma olinmaydi.';

  @override
  String get sessionExpired => 'Sessiya tugadi. Qaytadan kiring.';

  @override
  String get invalidCredentials => 'Telefon raqam yoki parol notoʻgʻri.';

  @override
  String get accountNoAccess =>
      'Bu ilova korxona xodimlari uchun. Hisobingizda faol korxona ruxsati yoʻq — egasiga murojaat qiling.';

  @override
  String get accountForAdminPanel => 'Bu hisob administrator paneli uchun. Ilovaga korxona xodimi hisobi bilan kiring.';

  @override
  String get signInTitle => 'Korxona hisobiga kirish';

  @override
  String get signInSubtitle => 'Korxona egasi yoki xodimi sifatida kiring.';

  @override
  String get password => 'Parol';

  @override
  String get signIn => 'Kirish';

  @override
  String get loginWithEmail => 'Elektron pochta bilan kirish';

  @override
  String get loginWithPhone => 'Telefon raqam bilan kirish';

  @override
  String get forgotPasswordHint => 'Parolni unutdingizmi? Korxona egasi yangi parol oʻrnatib beradi.';

  @override
  String get navHome => 'Bosh sahifa';

  @override
  String get navOrders => 'Buyurtmalar';

  @override
  String get navCustomers => 'Mijozlar';

  @override
  String get navPayments => 'Toʻlovlar';

  @override
  String get navMore => 'Koʻproq';

  @override
  String get roleOwner => 'Egasi';

  @override
  String get roleEmployee => 'Xodim';

  @override
  String get actorCustomer => 'Mijoz';

  @override
  String get factorySuspended => 'Korxona vaqtincha toʻxtatilgan. Platforma maʼmuriyatiga murojaat qiling.';

  @override
  String get noPermissionsTitle => 'Sizga hali ruxsat berilmagan';

  @override
  String get noPermissionsHint => 'Korxona egasiga murojaat qiling — u sizga kerakli ruxsatlarni beradi.';

  @override
  String get workQueue => 'Bugungi ish';

  @override
  String get workQueueEmpty => 'Hozircha kutayotgan ish yoʻq';

  @override
  String get byStatus => 'Holatlar boʻyicha';

  @override
  String get newOrder => 'Yangi buyurtma';

  @override
  String get newCustomer => 'Yangi mijoz';

  @override
  String get cashCollected => 'Qabul qilingan pul';

  @override
  String get netCash => 'Sof tushum';

  @override
  String get receivables => 'Mijozlar qarzi';

  @override
  String ordersWithBalance(int count) {
    return '$count ta buyurtma';
  }

  @override
  String get report => 'Hisobot';

  @override
  String get attentionNeedsAcceptance => 'Qabul qilishni kutmoqda';

  @override
  String get attentionNeedsMeasurement => 'Oʻlchash kerak';

  @override
  String get attentionAwaitingConfirmation => 'Mijoz tasdigʻi kutilmoqda';

  @override
  String get attentionReadyToWash => 'Yuvishga tayyor';

  @override
  String get attentionReadyForDelivery => 'Yetkazib berishga tayyor';

  @override
  String get attentionReadyForCollection => 'Olib ketishni kutmoqda';

  @override
  String get attentionOutstanding => 'Toʻlov kutilmoqda';

  @override
  String get statusPending => 'Yangi';

  @override
  String get statusAccepted => 'Qabul qilindi';

  @override
  String get statusRejected => 'Rad etildi';

  @override
  String get statusPickup => 'Olib ketilmoqda';

  @override
  String get statusReceived => 'Korxonada';

  @override
  String get statusMeasuring => 'Oʻlchanmoqda';

  @override
  String get statusWashing => 'Yuvishda';

  @override
  String get statusDrying => 'Quritishda';

  @override
  String get statusReady => 'Tayyor';

  @override
  String get statusDelivering => 'Yetkazilmoqda';

  @override
  String get statusCompleted => 'Yakunlandi';

  @override
  String get statusCancelled => 'Bekor qilindi';

  @override
  String get statusUnknown => 'Nomaʼlum holat';

  @override
  String get advancePickup => 'Olib ketishga chiqildi';

  @override
  String get advanceReceived => 'Korxonaga keltirildi';

  @override
  String get advanceMeasuring => 'Oʻlchashni boshlash';

  @override
  String get advanceWashing => 'Yuvishni boshlash';

  @override
  String get advanceDrying => 'Quritishga oʻtkazish';

  @override
  String get advanceReady => 'Tayyor deb belgilash';

  @override
  String get advanceDelivering => 'Yetkazib berishga chiqarish';

  @override
  String get advanceCompleted => 'Topshirildi — yakunlash';

  @override
  String statusChanged(String status) {
    return 'Holat: $status';
  }

  @override
  String workflowProgress(int step, int total, String status) {
    return '$step-bosqich / $total: $status';
  }

  @override
  String get paymentUnpaid => 'Toʻlanmagan';

  @override
  String get paymentPartial => 'Qisman toʻlangan';

  @override
  String get paymentPaid => 'Toʻlangan';

  @override
  String get paymentOverpaid => 'Ortiqcha toʻlangan';

  @override
  String get methodCash => 'Naqd';

  @override
  String get methodCard => 'Karta';

  @override
  String get methodBankTransfer => 'Bank oʻtkazmasi';

  @override
  String get methodOnline => 'Onlayn';

  @override
  String get kindMain => 'Asosiy xizmat';

  @override
  String get kindAdditional => 'Qoʻshimcha xizmat';

  @override
  String get kindDelivery => 'Yetkazib berish';

  @override
  String get searchOrdersHint => 'Raqam, mijoz ismi yoki telefon';

  @override
  String get filters => 'Saralash';

  @override
  String get filterWorkQueue => 'Ish navbati';

  @override
  String get filterStatus => 'Holat';

  @override
  String get filterPayment => 'Toʻlov';

  @override
  String get resetFilters => 'Tozalash';

  @override
  String get showResults => 'Koʻrsatish';

  @override
  String get ordersEmpty => 'Hozircha buyurtmalar yoʻq';

  @override
  String get ordersNoMatch => 'Mos buyurtma topilmadi';

  @override
  String get ordersNoMatchHint => 'Qidiruv yoki saralashni oʻzgartiring.';

  @override
  String get sourceApp => 'Ilovadan';

  @override
  String get sourceManual => 'Korxonada yaratilgan';

  @override
  String get estimateShort => 'Taxminiy';

  @override
  String get finalShort => 'Yakuniy';

  @override
  String remainingAmount(String amount) {
    return 'Qoldiq: $amount';
  }

  @override
  String get order => 'Buyurtma';

  @override
  String get copyNumber => 'Raqamdan nusxa olish';

  @override
  String get withPickup => 'Olib ketish bilan';

  @override
  String get withDelivery => 'Yetkazib berish bilan';

  @override
  String get awaitingCustomer => 'Mijoz tasdigʻi kutilmoqda';

  @override
  String get awaitingCustomerHint => 'Yakuniy narx mijozga yuborildi. Mijoz tasdiqlagach yuvish boshlanadi.';

  @override
  String get noActionsForYou => 'Hozir bu buyurtma boʻyicha siz bajarishingiz mumkin boʻlgan amal yoʻq.';

  @override
  String get accept => 'Qabul qilish';

  @override
  String get reject => 'Rad etish';

  @override
  String get rejectOrder => 'Buyurtmani rad etish';

  @override
  String get cancelOrder => 'Buyurtmani bekor qilish';

  @override
  String get reasonVisibleToCustomer => 'Sabab mijozga koʻrinadi.';

  @override
  String get orderAccepted => 'Buyurtma qabul qilindi';

  @override
  String get orderRejected => 'Buyurtma rad etildi';

  @override
  String get orderCancelled => 'Buyurtma bekor qilindi';

  @override
  String get finalize => 'Yakuniy narxni hisoblash';

  @override
  String get finalizeTitle => 'Yakuniy narx hisoblansinmi?';

  @override
  String get finalizeMessage =>
      'Oʻlchovlar boʻyicha yakuniy narx hisoblanadi va mijozga tasdiqlash uchun yuboriladi. Keyin oʻlchovlarni oʻzgartirib boʻlmaydi.';

  @override
  String get finalPriceReady => 'Yakuniy narx hisoblandi';

  @override
  String get confirmOnBehalf => 'Mijoz nomidan tasdiqlash';

  @override
  String get confirmOnBehalfTitle => 'Mijoz narxni tasdiqladimi?';

  @override
  String get confirmOnBehalfMessage => 'Mijoz yakuniy narxni (masalan, telefonda) tasdiqlagan boʻlsa davom eting.';

  @override
  String get finalPriceConfirmed => 'Yakuniy narx tasdiqlandi';

  @override
  String get recordPayment => 'Toʻlovni qayd etish';

  @override
  String get paymentRecorded => 'Toʻlov qayd etildi';

  @override
  String get finalPrice => 'Yakuniy narx';

  @override
  String get estimate => 'Taxminiy narx';

  @override
  String get difference => 'Farq';

  @override
  String confirmedAt(String date) {
    return 'Tasdiqlangan: $date';
  }

  @override
  String get customer => 'Mijoz';

  @override
  String get customerRegistered => 'Ilova foydalanuvchisi';

  @override
  String get customerWalkIn => 'Korxona mijozi';

  @override
  String get customerBlocked => 'Bloklangan';

  @override
  String get callCustomer => 'Mijozga qoʻngʻiroq qilish';

  @override
  String get items => 'Gilamlar va xizmatlar';

  @override
  String get addItem => 'Qoʻshish';

  @override
  String get itemAdded => 'Qoʻshildi';

  @override
  String get measured => 'Oʻlchangan';

  @override
  String get notMeasured => 'Hali oʻlchanmagan';

  @override
  String get measure => 'Oʻlchash';

  @override
  String get remeasure => 'Qayta oʻlchash';

  @override
  String get measureItem => 'Oʻlchov';

  @override
  String get length => 'Uzunligi';

  @override
  String get width => 'Eni';

  @override
  String get quantity => 'Soni';

  @override
  String get sideInvalid => 'Masalan: 3,5';

  @override
  String get quantityInvalid => 'Butun son kiriting.';

  @override
  String get measurementServerNote => 'Maydon va summani server hisoblaydi.';

  @override
  String get saveMeasurement => 'Oʻlchovni saqlash';

  @override
  String get measurementSaved => 'Oʻlchov saqlandi';

  @override
  String get moneySection => 'Hisob-kitob';

  @override
  String get subtotal => 'Xizmatlar';

  @override
  String get extras => 'Qoʻshimcha xizmatlar';

  @override
  String get deliveryCharge => 'Olib ketish / yetkazish';

  @override
  String get discount => 'Chegirma';

  @override
  String get discountHint => 'Faqat yakuniy narxdan oldin.';

  @override
  String get discountFixed => 'Summa';

  @override
  String get discountPercent => 'Foiz';

  @override
  String get discountValue => 'Chegirma miqdori';

  @override
  String get removeDiscount => 'Chegirmani olib tashlash';

  @override
  String get minimumAdjustment => 'Minimal buyurtmagacha';

  @override
  String get payable => 'Toʻlanishi kerak';

  @override
  String get paid => 'Toʻlangan';

  @override
  String get remaining => 'Qoldiq';

  @override
  String get credit => 'Ortiqcha toʻlov';

  @override
  String get creditHint =>
      'Ortiqcha toʻlovni «Qaytarish» orqali mijozga qaytaring; u boshqa buyurtmaga avtomatik oʻtkazilmaydi.';

  @override
  String get payments => 'Toʻlovlar';

  @override
  String get details => 'Tafsilotlar';

  @override
  String get pickupAddress => 'Olib ketish manzili';

  @override
  String get deliveryAddress => 'Yetkazish manzili';

  @override
  String get customerNote => 'Mijoz izohi';

  @override
  String get internalNote => 'Ichki izoh';

  @override
  String get internalNoteHint => 'Faqat korxona xodimlari koʻradi.';

  @override
  String get timeline => 'Tarix';

  @override
  String get eventCreated => 'Buyurtma yaratildi';

  @override
  String get eventFinalPriced => 'Yakuniy narx hisoblandi';

  @override
  String get eventFinalConfirmed => 'Yakuniy narx tasdiqlandi';

  @override
  String get eventFinalDeclined => 'Mijoz yakuniy narxni rad etdi';

  @override
  String get paymentAmountHint => 'Qoldiqdan oshmasligi kerak.';

  @override
  String get payFullRemaining => 'Butun qoldiqni kiritish';

  @override
  String get paymentMethod => 'Toʻlov usuli';

  @override
  String get paymentReference => 'Chek / tranzaksiya raqami';

  @override
  String get chooseCustomer => 'Mijozni tanlang';

  @override
  String get noItemsYet => 'Hali gilam yoki xizmat qoʻshilmagan.';

  @override
  String get quoteOnCreate => 'Narx buyurtma yaratilganda server tomonidan hisoblanadi.';

  @override
  String get quoteUnavailable => 'Narxni hozir hisoblab boʻlmadi.';

  @override
  String get estimateHint => 'Taxminiy narx. Yakuniy narx oʻlchovdan keyin aniqlanadi.';

  @override
  String get fulfilment => 'Olib ketish va yetkazish';

  @override
  String get addressRequired => 'Manzilni kiriting.';

  @override
  String get createOrder => 'Buyurtma yaratish';

  @override
  String orderCreated(String number) {
    return '$number buyurtma yaratildi';
  }

  @override
  String get searchCustomersHint => 'Ism, telefon yoki pochta';

  @override
  String get filterAll => 'Hammasi';

  @override
  String get withBalance => 'Qarzdorlar';

  @override
  String get customersEmpty => 'Hozircha mijozlar yoʻq';

  @override
  String get customersNoMatch => 'Mos mijoz topilmadi';

  @override
  String ordersCount(int count) {
    return '$count ta buyurtma';
  }

  @override
  String debt(String amount) {
    return 'Qarz: $amount';
  }

  @override
  String get debtLabel => 'Qarz';

  @override
  String get blockCustomer => 'Mijozni bloklash';

  @override
  String get block => 'Bloklash';

  @override
  String get unblock => 'Blokdan chiqarish';

  @override
  String blockedReason(String reason) {
    return 'Sabab: $reason';
  }

  @override
  String get customerBlockedDone => 'Mijoz bloklandi';

  @override
  String get customerUnblocked => 'Mijoz blokdan chiqarildi';

  @override
  String get statistics => 'Statistika';

  @override
  String get ordersTotal => 'Buyurtmalar';

  @override
  String ordersBreakdown(int open, int done, int closed) {
    return 'Faol: $open · yakunlangan: $done · bekor: $closed';
  }

  @override
  String get totalBilled => 'Jami hisoblangan';

  @override
  String get totalPaid => 'Jami toʻlangan';

  @override
  String get averageOrder => 'Oʻrtacha buyurtma';

  @override
  String get orderHistory => 'Buyurtmalar tarixi';

  @override
  String get paymentsEmpty => 'Toʻlovlar yoʻq';

  @override
  String get editCustomer => 'Mijozni tahrirlash';

  @override
  String get customerNotesHint => 'Faqat korxona koʻradi.';

  @override
  String get journal => 'Jurnal';

  @override
  String get dueNow => 'Toʻlov kutilmoqda';

  @override
  String get allMethods => 'Barcha usullar';

  @override
  String get received => 'Qabul qilindi';

  @override
  String paymentsCount(int count) {
    return '$count ta toʻlov';
  }

  @override
  String get refunds => 'Qaytarilgan';

  @override
  String get netReceived => 'Sof tushum';

  @override
  String get paymentNotCompleted => 'Yakunlanmagan toʻlov';

  @override
  String get nothingDue => 'Toʻlov kutilayotgan buyurtma yoʻq';

  @override
  String get servicesAndPrices => 'Xizmatlar va narxlar';

  @override
  String get servicesEmpty => 'Hozircha xizmatlar yoʻq';

  @override
  String get newService => 'Yangi xizmat';

  @override
  String get editService => 'Xizmatni tahrirlash';

  @override
  String get service => 'Xizmat';

  @override
  String get serviceName => 'Xizmat nomi';

  @override
  String get serviceKind => 'Xizmat turi';

  @override
  String get pricingUnit => 'Narx birligi';

  @override
  String get kindUnitFixedHint => 'Tur va birlik yaratilgandan keyin oʻzgarmaydi.';

  @override
  String get startingPrice => 'Boshlangʻich narx';

  @override
  String get noPrice => 'Narx belgilanmagan';

  @override
  String get currentPrice => 'Hozirgi narx';

  @override
  String get newPrice => 'Yangi narx';

  @override
  String get newPriceHint => 'Yangi narx hoziroq kuchga kiradi. Mavjud buyurtmalar eski narxda qoladi.';

  @override
  String get priceChanged => 'Narx yangilandi';

  @override
  String get priceHistory => 'Narxlar tarixi';

  @override
  String get serviceActivated => 'Xizmat faollashtirildi';

  @override
  String get serviceDeactivated => 'Xizmat toʻxtatildi';

  @override
  String get employees => 'Xodimlar';

  @override
  String get employee => 'Xodim';

  @override
  String get employeesEmpty => 'Hozircha xodimlar yoʻq';

  @override
  String get newEmployee => 'Yangi xodim';

  @override
  String get position => 'Lavozim';

  @override
  String get employeeSuspended => 'Kirish bloklangan';

  @override
  String get employeeInactive => 'Faol emas';

  @override
  String get lastLogin => 'Oxirgi kirish';

  @override
  String get permissions => 'Ruxsatlar';

  @override
  String get noPermissionsGranted => 'Ruxsatlar berilmagan.';

  @override
  String get permissionsDefaultNone => 'Standart holatda yangi xodimda hech qanday ruxsat yoʻq.';

  @override
  String get savePermissions => 'Ruxsatlarni saqlash';

  @override
  String get permissionsSaved => 'Ruxsatlar saqlandi — keyingi soʻrovdan kuchga kiradi';

  @override
  String get access => 'Kirish huquqi';

  @override
  String get activateEmployee => 'Faollashtirish';

  @override
  String get deactivateEmployee => 'Ishdan vaqtincha chetlatish';

  @override
  String get deactivateEmployeeHint => 'Korxona maʼlumotlariga kira olmaydi.';

  @override
  String get suspendEmployee => 'Kirishni bloklash';

  @override
  String get suspendEmployeeHint => 'Barcha qurilmalardan darhol chiqariladi.';

  @override
  String get signOutEverywhere => 'Barcha qurilmalardan chiqarish';

  @override
  String get sessionsEnded => 'Sessiyalar yakunlandi';

  @override
  String get resetPassword => 'Parolni tiklash';

  @override
  String get resetPasswordHint => 'Xodim barcha qurilmalardan chiqariladi.';

  @override
  String get passwordReset => 'Parol yangilandi';

  @override
  String get removeEmployee => 'Xodimni oʻchirish';

  @override
  String get removeEmployeeHint => 'Ish tarixi saqlanadi, kirish yopiladi.';

  @override
  String get employeeRemoved => 'Xodim oʻchirildi';

  @override
  String get factory => 'Korxona';

  @override
  String get factoryProfile => 'Korxona profili';

  @override
  String get displayName => 'Nomi';

  @override
  String get settings => 'Sozlamalar';

  @override
  String get acceptsOrders => 'Buyurtma qabul qilish';

  @override
  String get acceptsOrdersHint => 'Oʻchirilsa, ilovadan yangi buyurtma kelmaydi.';

  @override
  String get acceptsPickup => 'Olib ketish xizmati';

  @override
  String get acceptsDelivery => 'Yetkazib berish xizmati';

  @override
  String get minimumOrder => 'Minimal buyurtma';

  @override
  String get workingHours => 'Ish vaqti';

  @override
  String get serviceDistricts => 'Xizmat koʻrsatadigan tumanlar';

  @override
  String get serviceDistrictsHint =>
      'Gilamni olib keta oladigan tumanlaringizni belgilang. Mijozlar sizni faqat shu tumanlarda koʻradi.';

  @override
  String get serviceDistrictsNone => 'Tanlanmagan: mijozlar sizni tuman boʻyicha topa olmaydi';

  @override
  String serviceDistrictsCount(int count) {
    return 'Tanlangan: $count ta';
  }

  @override
  String get districtOpen => 'Mijozlarga ochiq';

  @override
  String get districtNotOpen => 'Hali ochilmagan, oldindan tanlash mumkin';

  @override
  String get selectAllDistricts => 'Hammasini tanlash';

  @override
  String get clearDistricts => 'Tanlovni olib tashlash';

  @override
  String get readOnlyHint => 'Koʻrish rejimi: oʻzgartirish uchun ruxsat kerak.';

  @override
  String get open => 'Ochiq';

  @override
  String get closed => 'Dam olish';

  @override
  String get opensAt => 'Ochiladi';

  @override
  String get closesAt => 'Yopiladi';

  @override
  String get weekday1 => 'Dushanba';

  @override
  String get weekday2 => 'Seshanba';

  @override
  String get weekday3 => 'Chorshanba';

  @override
  String get weekday4 => 'Payshanba';

  @override
  String get weekday5 => 'Juma';

  @override
  String get weekday6 => 'Shanba';

  @override
  String get weekday7 => 'Yakshanba';

  @override
  String get ordersCreated => 'Yangi buyurtmalar';

  @override
  String get ordersCompleted => 'Yakunlangan';

  @override
  String get ordersCancelled => 'Bekor qilingan';

  @override
  String get billedValue => 'Yakunlanganlar summasi';

  @override
  String get expenses => 'Xarajatlar';

  @override
  String get operatingResult => 'Natija';

  @override
  String get operatingResultHint => 'Sof tushum − xarajatlar (buxgalteriya foydasi emas)';

  @override
  String get activity => 'Faoliyat';

  @override
  String get fromCustomers => 'Mijozlardan';

  @override
  String get allEvents => 'Barchasi';

  @override
  String get activityEmpty => 'Hozircha voqealar yoʻq';

  @override
  String get activityNewAppOrder => 'Ilovadan yangi buyurtma';

  @override
  String activityFinalPriced(String amount) {
    return 'Yakuniy narx yuborildi: $amount';
  }

  @override
  String get activityCustomerConfirmed => 'Mijoz narxni tasdiqladi';

  @override
  String get activityCustomerDeclined => 'Mijoz narxni rad etdi';

  @override
  String get activityCustomerCancelled => 'Mijoz buyurtmani bekor qildi';

  @override
  String get work => 'Ish';

  @override
  String get account => 'Hisob';

  @override
  String get language => 'Til';

  @override
  String get changePassword => 'Parolni oʻzgartirish';

  @override
  String get currentPassword => 'Joriy parol';

  @override
  String get newPassword => 'Yangi parol';

  @override
  String get confirmPassword => 'Parolni takrorlang';

  @override
  String get passwordRules => '8–72 belgi, harf va raqam bilan.';

  @override
  String get passwordsDoNotMatch => 'Parollar mos emas.';

  @override
  String get passwordChanged => 'Parol oʻzgartirildi';

  @override
  String get logout => 'Chiqish';

  @override
  String get logoutConfirm => 'Hisobdan chiqasizmi?';

  @override
  String get permFactoryView => 'Korxona profilini koʻrish';

  @override
  String get permFactoryManage => 'Korxona profilini oʻzgartirish';

  @override
  String get permEmployeesView => 'Xodimlarni koʻrish';

  @override
  String get permEmployeesCreate => 'Xodim qoʻshish';

  @override
  String get permEmployeesUpdate => 'Xodimlarni boshqarish';

  @override
  String get permEmployeesDelete => 'Xodimlarni oʻchirish';

  @override
  String get permCustomersView => 'Mijozlarni koʻrish';

  @override
  String get permCustomersCreate => 'Mijoz qoʻshish';

  @override
  String get permCustomersUpdate => 'Mijozlarni oʻzgartirish va bloklash';

  @override
  String get permOrdersView => 'Buyurtmalarni koʻrish';

  @override
  String get permOrdersCreate => 'Buyurtma yaratish';

  @override
  String get permOrdersUpdate => 'Buyurtmalarni tahrirlash';

  @override
  String get permOrdersMeasure => 'Oʻlchash va yakuniy narx';

  @override
  String get permOrdersStatusUpdate => 'Buyurtma holatini oʻzgartirish';

  @override
  String get permPaymentsView => 'Toʻlovlarni koʻrish';

  @override
  String get permPaymentsCreate => 'Toʻlov qabul qilish';

  @override
  String get permExpensesView => 'Xarajatlarni koʻrish';

  @override
  String get permExpensesCreate => 'Xarajat qoʻshish';

  @override
  String get permExpensesUpdate => 'Xarajatlarni oʻzgartirish';

  @override
  String get permExpensesDelete => 'Xarajatlarni oʻchirish';

  @override
  String get permPricingView => 'Narxlarni koʻrish';

  @override
  String get permPricingManage => 'Narx va chegirmalarni boshqarish';

  @override
  String get permServicesView => 'Xizmatlarni koʻrish';

  @override
  String get permServicesManage => 'Xizmatlarni boshqarish';

  @override
  String get permReportsView => 'Hisobotlar';

  @override
  String get permAnalyticsView => 'Tahlil';

  @override
  String get permPromotionsView => 'Aksiyalarni koʻrish';

  @override
  String get permPromotionsManage => 'Aksiyalarni boshqarish';

  @override
  String get permSubscriptionView => 'Obunani koʻrish';

  @override
  String get permSubscriptionManage => 'Obunani boshqarish';

  @override
  String get permSettingsView => 'Sozlamalarni koʻrish';

  @override
  String get permSettingsManage => 'Sozlamalarni oʻzgartirish';

  @override
  String get permAuditLogView => 'Oʻzgarishlar jurnali';

  @override
  String get permGroupAnalytics => 'Tahlil';

  @override
  String get permGroupAuditLog => 'Jurnal';

  @override
  String get permGroupCustomers => 'Mijozlar';

  @override
  String get permGroupEmployees => 'Xodimlar';

  @override
  String get permGroupExpenses => 'Xarajatlar';

  @override
  String get permGroupFactory => 'Korxona';

  @override
  String get permGroupOrders => 'Buyurtmalar';

  @override
  String get permGroupPayments => 'Toʻlovlar';

  @override
  String get permGroupPricing => 'Narxlar';

  @override
  String get permGroupPromotions => 'Aksiyalar';

  @override
  String get permGroupReports => 'Hisobotlar';

  @override
  String get permGroupServices => 'Xizmatlar';

  @override
  String get permGroupSettings => 'Sozlamalar';

  @override
  String get permGroupSubscription => 'Obuna';

  @override
  String get periodWeek => 'Hafta';

  @override
  String get periodMonth => 'Oy';

  @override
  String get periodQuarter => 'Chorak';

  @override
  String get periodYear => 'Yil';

  @override
  String get periodCustom => 'Boshqa';

  @override
  String get previousPeriod => 'Oldingi davr';

  @override
  String get nextPeriod => 'Keyingi davr';

  @override
  String quarterLabel(String quarter, String year) {
    return '$quarter-chorak, $year';
  }

  @override
  String get byPaymentMethod => 'Toʻlov usullari boʻyicha';

  @override
  String collectedAndRefunded(String collected, String refunded) {
    return 'Qabul: $collected · Qaytarildi: $refunded';
  }

  @override
  String get expensesByCategory => 'Xarajatlar turlari boʻyicha';

  @override
  String get noExpensesInPeriod => 'Bu davrda xarajat yoʻq';

  @override
  String entriesCount(int count) {
    return '$count ta yozuv';
  }

  @override
  String get pointInTime => 'hozirgi holat';

  @override
  String get creditsToRefund => 'Qaytarilishi kerak';

  @override
  String get showOrders => 'Buyurtmalarni koʻrish';

  @override
  String get categoryElectricity => 'Elektr energiyasi';

  @override
  String get categoryWater => 'Suv';

  @override
  String get categoryGas => 'Gaz';

  @override
  String get categoryRent => 'Ijara';

  @override
  String get categorySalary => 'Ish haqi';

  @override
  String get categoryDetergent => 'Yuvish vositalari';

  @override
  String get categoryTransport => 'Transport';

  @override
  String get categoryEquipmentRepair => 'Uskuna taʼmiri';

  @override
  String get categoryAdvertising => 'Reklama';

  @override
  String get categoryOther => 'Boshqa';

  @override
  String get refund => 'Qaytarish';

  @override
  String refundableAmount(String amount) {
    return 'Qaytarish mumkin: $amount';
  }

  @override
  String get refundAmountHint => 'Mijozga qaytariladigan summa. Ortiqcha toʻlovdan oshmasligi kerak.';

  @override
  String get refundMethod => 'Qaytarish usuli';

  @override
  String get notes => 'Izoh';

  @override
  String get refundConfirmTitle => 'Pulni qaytarasizmi?';

  @override
  String refundConfirmMessage(String amount, String method) {
    return 'Mijozga $amount ($method) qaytariladi. Bu yozuv oʻchirilmaydi.';
  }

  @override
  String get refundRecorded => 'Qaytarish qayd etildi';

  @override
  String get errorNoCredit => 'Bu buyurtmada qaytariladigan ortiqcha toʻlov yoʻq.';

  @override
  String get errorRefundExceedsCredit => 'Summa ortiqcha toʻlovdan katta.';

  @override
  String get addExpense => 'Xarajat qoʻshish';

  @override
  String get editExpense => 'Xarajatni tahrirlash';

  @override
  String get expense => 'Xarajat';

  @override
  String get allCategories => 'Barcha turlar';

  @override
  String get expensesTotal => 'Jami xarajatlar';

  @override
  String get expensesEmpty => 'Bu davrda xarajatlar yoʻq';

  @override
  String get receipt => 'Chek';

  @override
  String get noReceipt => 'Chek biriktirilmagan';

  @override
  String get receiptUnavailable => 'Chekni yuklab boʻlmadi';

  @override
  String get addReceipt => 'Chek biriktirish';

  @override
  String get replaceReceipt => 'Chekni almashtirish';

  @override
  String get removeReceipt => 'Chekni olib tashlash';

  @override
  String get receiptHint => 'Rasm (JPG, PNG, WEBP), 5 MB gacha';

  @override
  String get receiptSaved => 'Chek saqlandi';

  @override
  String get receiptRemoved => 'Chek olib tashlandi';

  @override
  String get takePhoto => 'Suratga olish';

  @override
  String get chooseFromGallery => 'Galereyadan tanlash';

  @override
  String get category => 'Turi';

  @override
  String get chooseCategory => 'Xarajat turini tanlang';

  @override
  String get expenseDate => 'Sana';

  @override
  String get expenseRecorded => 'Xarajat qoʻshildi';

  @override
  String get expenseDeleted => 'Xarajat oʻchirildi';

  @override
  String get deleteExpenseTitle => 'Xarajatni oʻchirasizmi?';

  @override
  String get deleteExpenseMessage => 'Xarajat hisobotlardan chiqariladi, lekin tarixda saqlanadi.';

  @override
  String get recordedBy => 'Kiritdi';

  @override
  String get editedBy => 'Tahrirladi';

  @override
  String get analytics => 'Tahlil';

  @override
  String get trend => 'Dinamika';

  @override
  String get noMoneyInPeriod => 'Bu davrda tushum va xarajat yoʻq';

  @override
  String get servicesAnalytics => 'Xizmatlar';

  @override
  String get customersAnalytics => 'Mijozlar';

  @override
  String get noCompletedOrders => 'Bu davrda yakunlangan buyurtmalar yoʻq';

  @override
  String itemsCount(int count) {
    return '$count ta pozitsiya';
  }

  @override
  String piecesCount(String quantity) {
    return '$quantity dona';
  }

  @override
  String timesCount(String quantity) {
    return '$quantity marta';
  }

  @override
  String percent(String value) {
    return '$value %';
  }

  @override
  String get servicesTotal => 'Xizmatlar jami';

  @override
  String get orderAdjustments => 'Buyurtma tuzatishlari';

  @override
  String get orderAdjustmentsHint => 'Minimal buyurtma qoʻshimchasi − chegirmalar';

  @override
  String get activeCustomers => 'Faol mijozlar';

  @override
  String get activeCustomersHint => 'Shu davrda buyurtma berganlar';

  @override
  String get newCustomers => 'Yangi mijozlar';

  @override
  String get returningCustomers => 'Qaytgan mijozlar';

  @override
  String get customersWithBalance => 'Qarzdor mijozlar';

  @override
  String get topCustomers => 'Eng yirik mijozlar';

  @override
  String get subscription => 'Obuna';

  @override
  String get subscriptionPlan => 'Tarif';

  @override
  String get subStateTrialing => 'Sinov davri';

  @override
  String get subStateActive => 'Faol';

  @override
  String get subStatePastDue => 'Toʻlov kutilmoqda';

  @override
  String get subStateExpired => 'Muddati tugagan';

  @override
  String get subStateCancelled => 'Bekor qilingan';

  @override
  String get subStateNone => 'Obuna yoʻq';

  @override
  String trialUntil(String date) {
    return 'Sinov davri $date gacha';
  }

  @override
  String paidUntil(String date) {
    return '$date gacha toʻlangan';
  }

  @override
  String endsOn(String date) {
    return '$date da tugaydi';
  }

  @override
  String renewBefore(String date) {
    return '$date gacha yangilang, keyin ilova faqat koʻrish rejimiga oʻtadi.';
  }

  @override
  String get readOnlyBanner => 'Obuna tugagan: maʼlumotlarni koʻrish mumkin, oʻzgartirib boʻlmaydi.';

  @override
  String pastDueBanner(String date) {
    return 'Obuna toʻlovi kutilmoqda: $date gacha yangilang.';
  }

  @override
  String get renewalNote =>
      'Obunani yangilash yoki tarifni oʻzgartirish uchun platforma maʼmuriyatiga murojaat qiling. Ilova ichida toʻlov yoʻq.';

  @override
  String get planIncludes => 'Tarifga kiradi';

  @override
  String get featureAnalytics => 'Tahlil';

  @override
  String get featureExports => 'Excelga yuklash';

  @override
  String get featureAdvancedReports => 'Kengaytirilgan hisobotlar (chorak, yil)';

  @override
  String employeesUsage(int count, int total) {
    return 'Xodimlar: $count / $total';
  }

  @override
  String employeesUnlimited(int count) {
    return 'Xodimlar: $count (cheklovsiz)';
  }

  @override
  String get subscriptionPayments => 'Obuna toʻlovlari';

  @override
  String get noSubscriptionPayments => 'Hali toʻlov yoʻq';

  @override
  String pricePerMonth(String price) {
    return '$price / oy';
  }

  @override
  String pricePerYear(String price) {
    return '$price / yil';
  }

  @override
  String get featureUnavailable => 'Tarifingizga kirmaydi';

  @override
  String get featureUnavailableAnalytics =>
      'Tahlil boʻlimi joriy tarifda yoʻq. Tarifni oʻzgartirish uchun platformaga murojaat qiling.';

  @override
  String get featureUnavailableAdvanced =>
      'Chorak, yil va 31 kundan uzun davrlar kengaytirilgan hisobotlar bilan ochiladi.';

  @override
  String get featureUnavailableExports => 'Excelga yuklash joriy tarifda yoʻq.';

  @override
  String get errorReadOnly => 'Obuna faol emas: oʻzgartirib boʻlmaydi. Obuna uchun platformaga murojaat qiling.';

  @override
  String get noSubscriptionBanner => 'Obuna yoʻq: maʼlumotlarni koʻrish mumkin, oʻzgartirib boʻlmaydi.';

  @override
  String errorPlanLimit(int total) {
    return 'Tarif boʻyicha xodimlar chegarasiga yetildi ($total).';
  }

  @override
  String get shareExcel => 'Excel faylini ulashish';

  @override
  String get activityHint => 'Bu yerda buyurtmalar tarixidagi voqealar koʻrinadi.';

  @override
  String get notifications => 'Bildirishnomalar';

  @override
  String get notificationsEmpty => 'Hozircha bildirishnomalar yoʻq';

  @override
  String get notificationsHint => 'Mijoz ilovasidan yangi buyurtmalar va mijozlarning javoblari shu yerda koʻrinadi.';

  @override
  String get notificationsMarkAllRead => 'Hammasini oʻqilgan deb belgilash';

  @override
  String get unreadLabel => 'Yangi';

  @override
  String get notifUnknown => 'Yangi xabar';

  @override
  String notifSubscriptionExpiring(int days, String date) {
    return 'Obuna $days kundan keyin tugaydi ($date)';
  }

  @override
  String get notifSubscriptionExpired => 'Obuna muddati tugadi: faqat koʻrish rejimi';

  @override
  String notifSubscriptionPaid(String amount, String date) {
    return 'Obuna toʻlovi qayd etildi: $amount, $date gacha';
  }

  @override
  String get errorTimeoutSafeRetry =>
      'Server javob bermadi. Maʼlumot saqlangan boʻlishi mumkin — qayta yuborish xavfsiz: u ikki marta yozilmaydi.';

  @override
  String get errorStorageUnavailable =>
      'Fayl xizmati vaqtincha ishlamayapti. Hech narsa saqlanmadi — birozdan soʻng qayta urinib koʻring.';

  @override
  String get errorServiceUnavailable => 'Xizmat vaqtincha ishlamayapti. Birozdan soʻng qayta urinib koʻring.';

  @override
  String get errorStillProcessing =>
      'Soʻrov hali bajarilmoqda. Bir necha soniyadan soʻng qayta urinib koʻring — u ikki marta yozilmaydi.';
}
