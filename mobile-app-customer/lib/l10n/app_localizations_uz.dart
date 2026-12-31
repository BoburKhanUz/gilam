// ignore: unused_import
import 'package:intl/intl.dart' as intl;

import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Uzbek (`uz`).
class AppLocalizationsUz extends AppLocalizations {
  AppLocalizationsUz([String locale = 'uz']) : super(locale);

  @override
  String get appName => 'GilamGo';

  @override
  String get devBadge => 'DEV';

  @override
  String get retry => 'Qayta urinib koʻrish';

  @override
  String get cancel => 'Bekor qilish';

  @override
  String get save => 'Saqlash';

  @override
  String get close => 'Yopish';

  @override
  String get continueAction => 'Davom etish';

  @override
  String get back => 'Orqaga';

  @override
  String get done => 'Tayyor';

  @override
  String get edit => 'Tahrirlash';

  @override
  String get delete => 'Oʻchirish';

  @override
  String get yes => 'Ha';

  @override
  String get no => 'Yoʻq';

  @override
  String get seeAll => 'Barchasi';

  @override
  String get requiredField => 'Toʻldirish shart.';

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
  String lineFormula(String quantity, String unit, String price) {
    return '$quantity $unit × $price';
  }

  @override
  String get errorNetwork => 'Internet aloqasi mavjud emas.';

  @override
  String get errorTimeout => 'Server javob bermadi. Qayta urinib koʻring.';

  @override
  String get errorServer => 'Serverda xatolik. Keyinroq urinib koʻring.';

  @override
  String get errorForbidden => 'Bu amalga ruxsat yoʻq.';

  @override
  String get errorNotFound => 'Maʼlumot topilmadi.';

  @override
  String get errorValidation => 'Maʼlumotlarni tekshiring.';

  @override
  String get errorRateLimited => 'Juda koʻp urinish. Biroz kuting.';

  @override
  String get errorRule => 'Amalni bajarib boʻlmadi.';

  @override
  String get errorUnknown => 'Nimadir xato ketdi.';

  @override
  String get errorFactoryUnavailable => 'Ushbu xizmat hozircha buyurtma qabul qilmayapti.';

  @override
  String get errorCustomerBlocked => 'Buyurtma berish hozircha mavjud emas.';

  @override
  String errorDetail(String detail) {
    return 'Tafsilot: $detail';
  }

  @override
  String get sessionExpired => 'Sessiya tugadi. Qaytadan kiring.';

  @override
  String get accountSuspended => 'Hisobingiz bloklangan.';

  @override
  String get accountForAdminPanel => 'Bu hisob administrator paneli uchun. Ilovaga mijoz hisobingiz bilan kiring.';

  @override
  String get accountForOrganizationApp => 'Bu hisob korxona ilovasi uchun. Ilovaga mijoz hisobingiz bilan kiring.';

  @override
  String get offlineBanner => 'Internet yoʻq — maʼlumotlar yangilanmagan boʻlishi mumkin.';

  @override
  String get offlineAction => 'Bu amal uchun internet kerak.';

  @override
  String get configErrorTitle => 'Ilova notoʻgʻri sozlangan';

  @override
  String get welcomeTitle => 'Gilamlaringizni tozalashning qulay usuli';

  @override
  String get welcomeSubtitle =>
      'Yaqin atrofdagi gilam yuvish xizmatlarini toping, narxni oldindan biling va buyurtmani kuzatib boring.';

  @override
  String get signIn => 'Kirish';

  @override
  String get phone => 'Telefon raqam';

  @override
  String get email => 'E-mail';

  @override
  String get emailOptional => 'E-mail (ixtiyoriy)';

  @override
  String get password => 'Parol';

  @override
  String get passwordConfirm => 'Parolni takrorlang';

  @override
  String get name => 'Ism';

  @override
  String get loginWithEmail => 'E-mail bilan kirish';

  @override
  String get loginWithPhone => 'Telefon raqam bilan kirish';

  @override
  String get phoneHint => 'XX XXX XX XX';

  @override
  String get unreadLabel => 'Yangi';

  @override
  String get phoneInvalid => 'Raqamni toʻliq kiriting: +998 XX XXX XX XX';

  @override
  String get passwordRules => 'Kamida 8 ta belgi, harf va raqam.';

  @override
  String get passwordsDontMatch => 'Parollar mos emas.';

  @override
  String get nameRequired => 'Ismingizni kiriting.';

  @override
  String get orDivider => 'yoki';

  @override
  String get telegramSignIn => 'Telegram orqali kirish';

  @override
  String get telegramStepStart => 'Botda “Start”ni bosing';

  @override
  String get telegramStepStartHint => 'Quyidagi tugma GilamGo botini ochadi';

  @override
  String get telegramStepPhone => 'Raqamingizni yuboring';

  @override
  String get telegramStepPhoneHint => 'Bot “Raqamni yuborish” tugmasini koʻrsatadi';

  @override
  String get telegramStepCode => 'Kodni nusxalab, ilovaga qayting';

  @override
  String get telegramStepCodeHint => '6 xonali kod darhol keladi';

  @override
  String get telegramOpen => 'Telegramni ochish';

  @override
  String get telegramOpenAgain => 'Telegramni qayta ochish';

  @override
  String get telegramCodeTitle => 'Kodni kiriting';

  @override
  String get telegramCodeHint => 'GilamGo boti yuborgan 6 xonali kodni kiriting.';

  @override
  String get telegramConfirm => 'Tasdiqlash';

  @override
  String get telegramPasteCode => 'Nusxalangan kodni qoʻyish';

  @override
  String get telegramNoCodeCopied => '6 xonali kod nusxalanmagan. Botda “Kodni nusxalash”ni bosing.';

  @override
  String get telegramCodeWrong => 'Kod notoʻgʻri yoki eskirgan. Tekshirib, qayta kiriting.';

  @override
  String get telegramNoCode => 'Kod kelmadimi? Botda “Start”ni qayta bosing.';

  @override
  String get telegramNotOpened => 'Telegram ochilmadi. U telefoningizda oʻrnatilganini tekshiring.';

  @override
  String get telegramExpired => 'Kirish vaqti tugadi. Telegramni ochib, qaytadan boshlang.';

  @override
  String get telegramUnavailable => 'Telegram orqali kirish hozircha ishlamayapti. SMS kod bilan kiring.';

  @override
  String get navHome => 'Bosh sahifa';

  @override
  String get navFactories => 'Korxonalar';

  @override
  String get navOrders => 'Buyurtmalar';

  @override
  String get navNotifications => 'Bildirishnomalar';

  @override
  String get navNotificationsTab => 'Xabarlar';

  @override
  String get closeWizard => 'Buyurtmani yopish';

  @override
  String get navProfile => 'Profil';

  @override
  String homeGreeting(String name) {
    return 'Salom, $name';
  }

  @override
  String get homeHeadline => 'Gilamlaringizni tozalashning qulay usuli';

  @override
  String get placeOrder => 'Buyurtma berish';

  @override
  String get nearbyServices => 'Yaqin atrofdagi korxonalar';

  @override
  String get popularServices => 'Korxonalar';

  @override
  String get activeOrder => 'Faol buyurtma';

  @override
  String get viewOrder => 'Buyurtmani koʻrish';

  @override
  String get recentOrders => 'Soʻnggi buyurtmalar';

  @override
  String get noOrdersYet => 'Hali buyurtmalar yoʻq';

  @override
  String get noOrdersHint => 'Birinchi buyurtmangizni bering — gilamlaringizni oʻzimiz olib ketamiz.';

  @override
  String get searchFactories => 'Nomi, shahar yoki tuman';

  @override
  String get nearby => 'Yaqin atrofda';

  @override
  String get allFactories => 'Barcha korxonalar';

  @override
  String get listView => 'Roʻyxat';

  @override
  String get mapView => 'Xarita';

  @override
  String get useMyLocation => 'Joylashuvimni aniqlash';

  @override
  String get locationDenied => 'Joylashuvga ruxsat berilmadi. Roʻyxatdan tanlang.';

  @override
  String get locationUnavailable => 'Joylashuvni aniqlab boʻlmadi.';

  @override
  String get noFactories => 'Hech narsa topilmadi';

  @override
  String get noFactoriesHint => 'Boshqa soʻz bilan qidirib koʻring.';

  @override
  String get noNearbyFactories => 'Yaqin atrofda xizmat topilmadi.';

  @override
  String get openNow => 'Hozir ochiq';

  @override
  String get closedNow => 'Hozir yopiq';

  @override
  String get hoursUnknown => 'Ish vaqti koʻrsatilmagan';

  @override
  String distanceKm(String km) {
    return '$km km';
  }

  @override
  String get pickupAvailable => 'Olib ketish';

  @override
  String get deliveryAvailable => 'Yetkazib berish';

  @override
  String minimumOrder(String amount) {
    return 'Minimal buyurtma: $amount';
  }

  @override
  String get notAcceptingOrders => 'Hozircha buyurtma qabul qilmayapti';

  @override
  String get services => 'Xizmatlar va narxlar';

  @override
  String get workingHours => 'Ish vaqti';

  @override
  String get contacts => 'Aloqa';

  @override
  String get call => 'Qoʻngʻiroq qilish';

  @override
  String get dayOff => 'Dam olish kuni';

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
  String get servicesMain => 'Tozalash';

  @override
  String get servicesExtra => 'Qoʻshimcha xizmatlar';

  @override
  String get servicesDelivery => 'Olib ketish va yetkazib berish';

  @override
  String get fulfilmentOffered => 'Olib ketish va yetkazib berish';

  @override
  String get noServices => 'Xizmatlar hali qoʻshilmagan.';

  @override
  String get statusPending => 'Kutilmoqda';

  @override
  String get statusAccepted => 'Tasdiqlandi';

  @override
  String get statusRejected => 'Rad etildi';

  @override
  String get statusPickup => 'Olib ketilmoqda';

  @override
  String get statusReceived => 'Korxonada';

  @override
  String get statusMeasuring => 'Oʻlchanmoqda';

  @override
  String get statusWashing => 'Yuvilmoqda';

  @override
  String get statusDrying => 'Quritilmoqda';

  @override
  String get statusReady => 'Tayyor';

  @override
  String get statusDelivering => 'Yetkazilmoqda';

  @override
  String get statusCompleted => 'Yakunlandi';

  @override
  String get statusCancelled => 'Bekor qilindi';

  @override
  String get statusUnknown => 'Holat yangilandi';

  @override
  String get awaitingConfirmation => 'Narx tasdiqlanishi kutilmoqda';

  @override
  String get priceConfirmed => 'Narx tasdiqlandi';

  @override
  String get finalPriced => 'Yakuniy narx aniqlandi';

  @override
  String get paymentUnpaid => 'Toʻlanmagan';

  @override
  String get paymentPartial => 'Qisman toʻlangan';

  @override
  String get paymentPaid => 'Toʻlangan';

  @override
  String get paymentOverpaid => 'Ortiqcha toʻlangan';

  @override
  String get paymentTitle => 'Toʻlov';

  @override
  String get payableTotal => 'Toʻlov summasi';

  @override
  String get paidAmount => 'Toʻlangan';

  @override
  String get remainingAmount => 'Qolgan';

  @override
  String get creditAmount => 'Sizga qaytariladi';

  @override
  String get paymentNote => 'Toʻlov korxonaning oʻzida qabul qilinadi (naqd yoki karta).';

  @override
  String get ordersActive => 'Faol';

  @override
  String get ordersHistory => 'Tarix';

  @override
  String get noActiveOrders => 'Faol buyurtmalar yoʻq';

  @override
  String get noClosedOrders => 'Yakunlangan buyurtmalar yoʻq';

  @override
  String orderTitle(String number) {
    return 'Buyurtma $number';
  }

  @override
  String get timeline => 'Buyurtma holati';

  @override
  String get orderItems => 'Xizmatlar';

  @override
  String estimatedSize(String size) {
    return 'Taxminiy: $size';
  }

  @override
  String get finalSize => 'Yakuniy oʻlcham';

  @override
  String get subtotalCleaning => 'Tozalash';

  @override
  String get additionalServices => 'Qoʻshimcha xizmatlar';

  @override
  String get deliveryCharge => 'Olib ketish / yetkazib berish';

  @override
  String get discount => 'Chegirma';

  @override
  String get minimumTopUp => 'Minimal buyurtma uchun qoʻshimcha';

  @override
  String get minimumOrderLabel => 'Minimal buyurtma';

  @override
  String get orderValue => 'Buyurtma qiymati';

  @override
  String get total => 'Jami';

  @override
  String get estimatedPrice => 'Taxminiy narx';

  @override
  String get finalPrice => 'Yakuniy narx';

  @override
  String get difference => 'Farq';

  @override
  String get estimateNote => 'Yakuniy narx oʻlchovdan keyin aniqlanadi.';

  @override
  String get pickupAddress => 'Olib ketish manzili';

  @override
  String get deliveryAddress => 'Yetkazib berish manzili';

  @override
  String get selfDropoffLabel => 'Gilamlarni oʻzingiz olib borasiz va olib ketasiz';

  @override
  String get yourNote => 'Izohingiz';

  @override
  String get cancelOrder => 'Buyurtmani bekor qilish';

  @override
  String get callFactory => 'Korxonaga qoʻngʻiroq';

  @override
  String get cancelReason => 'Bekor qilish sababi';

  @override
  String get reasonHint => 'Sababini qisqacha yozing';

  @override
  String get reasonTooShort => 'Kamida 3 ta belgi yozing.';

  @override
  String cancellationReason(String reason) {
    return 'Sabab: $reason';
  }

  @override
  String get orderCancelled => 'Buyurtma bekor qilindi';

  @override
  String createdAtLabel(String date) {
    return 'Yaratilgan: $date';
  }

  @override
  String get cannotCancelHint => 'Bekor qilish uchun korxonaga qoʻngʻiroq qiling.';

  @override
  String get finalPriceExplain => 'Gilamlaringiz oʻlchandi. Narxni tasdiqlasangiz, yuvish boshlanadi.';

  @override
  String get confirmPrice => 'Narxni tasdiqlash';

  @override
  String get declinePrice => 'Rad etish';

  @override
  String confirmPriceQuestion(String amount) {
    return 'Yakuniy narx $amount. Tasdiqlaysizmi?';
  }

  @override
  String get declineTitle => 'Narxni rad etish';

  @override
  String get declineExplain =>
      'Rad etsangiz, buyurtma bekor qilinadi. Gilamlarni qaytarish boʻyicha korxona siz bilan bogʻlanadi.';

  @override
  String get priceConfirmedToast => 'Narx tasdiqlandi. Yuvish tez orada boshlanadi.';

  @override
  String get wizardTitle => 'Yangi buyurtma';

  @override
  String get stepServices => 'Xizmatlar';

  @override
  String get stepFulfilment => 'Topshirish';

  @override
  String get stepReview => 'Tasdiqlash';

  @override
  String get addService => 'Qoʻshish';

  @override
  String get length => 'Uzunligi';

  @override
  String get width => 'Eni';

  @override
  String get area => 'Maydon';

  @override
  String get quantity => 'Miqdor';

  @override
  String get removeLine => 'Olib tashlash';

  @override
  String get needMainService => 'Kamida bitta tozalash xizmatini tanlang.';

  @override
  String get sizeInvalid => 'Metrda kiriting, masalan 3.60';

  @override
  String get quantityInvalid => 'Butun son kiriting.';

  @override
  String get fulfilmentTitle => 'Gilamlarni qanday topshirasiz?';

  @override
  String get pickupOption => 'Uydan olib ketish';

  @override
  String get pickupOptionHint => 'Korxona gilamlarni uyingizdan olib ketadi';

  @override
  String get deliveryOption => 'Uyga yetkazib berish';

  @override
  String get deliveryOptionHint => 'Tayyor gilamlar uyingizga keltiriladi';

  @override
  String get fulfilmentNotOffered =>
      'Bu korxona olib ketish va yetkazib berish xizmatini koʻrsatmaydi — gilamlarni oʻzingiz olib borasiz.';

  @override
  String get chooseAddress => 'Manzilni tanlang';

  @override
  String get addAddress => 'Manzil qoʻshish';

  @override
  String get deliveryChargeNote => 'Korxonaning olib ketish / yetkazish xizmati narxi hisobga qoʻshiladi.';

  @override
  String get noteToFactory => 'Korxonaga izoh (ixtiyoriy)';

  @override
  String get orderPlaced => 'Buyurtma yuborildi!';

  @override
  String get orderPlacedExplain => 'Korxona buyurtmani koʻrib chiqadi. Holatini shu yerda kuzatib borasiz.';

  @override
  String get estimateUpdating => 'Hisoblanmoqda…';

  @override
  String get estimateTitle => 'Taxminiy hisob';

  @override
  String get estimateUnavailable => 'Hozircha hisoblab boʻlmadi.';

  @override
  String get estimateEmpty => 'Xizmat qoʻshing — narx shu yerda hisoblanadi.';

  @override
  String get chooseFactoryFirst => 'Avval xizmat koʻrsatuvchi korxonani tanlang.';

  @override
  String get addresses => 'Manzillar';

  @override
  String get addressNew => 'Yangi manzil';

  @override
  String get addressEdit => 'Manzilni tahrirlash';

  @override
  String get addressTitle => 'Nomi';

  @override
  String get titleHome => 'Uy';

  @override
  String get titleWork => 'Ish';

  @override
  String get titleOther => 'Boshqa';

  @override
  String get addressLine => 'Manzil';

  @override
  String get addressLineHint => 'Shahar, tuman, koʻcha, uy';

  @override
  String get apartment => 'Xonadon';

  @override
  String get entrance => 'Podʼezd';

  @override
  String get floor => 'Qavat';

  @override
  String get deliveryNotes => 'Kuryer uchun izoh';

  @override
  String get pickOnMap => 'Xaritada belgilang';

  @override
  String get mapHint => 'Xaritani suring — belgi markazda turadi';

  @override
  String get defaultBadge => 'Asosiy';

  @override
  String get makeDefault => 'Asosiy qilish';

  @override
  String get deleteAddress => 'Manzilni oʻchirish';

  @override
  String get deleteAddressConfirm => 'Bu manzil oʻchirilsinmi? Avvalgi buyurtmalardagi manzil saqlanib qoladi.';

  @override
  String get noAddresses => 'Manzillar yoʻq';

  @override
  String get noAddressesHint => 'Olib ketish yoki yetkazib berish uchun manzil qoʻshing.';

  @override
  String get addressSaved => 'Manzil saqlandi';

  @override
  String get addressDeleted => 'Manzil oʻchirildi';

  @override
  String get editProfile => 'Profilni tahrirlash';

  @override
  String get firstName => 'Ism';

  @override
  String get lastName => 'Familiya';

  @override
  String get displayName => 'Koʻrinadigan ism';

  @override
  String get language => 'Til';

  @override
  String get languageUz => 'Oʻzbekcha';

  @override
  String get languageRu => 'Русский';

  @override
  String get privacy => 'Maxfiylik';

  @override
  String get account => 'Hisob';

  @override
  String get changePassword => 'Parolni oʻzgartirish';

  @override
  String get currentPassword => 'Joriy parol';

  @override
  String get newPassword => 'Yangi parol';

  @override
  String get passwordChanged => 'Parol oʻzgartirildi. Boshqa qurilmalardan chiqildi.';

  @override
  String get logout => 'Chiqish';

  @override
  String get logoutConfirm => 'Hisobdan chiqasizmi?';

  @override
  String get phoneVerified => 'Tasdiqlangan';

  @override
  String get phoneNotVerified => 'Tasdiqlanmagan';

  @override
  String get phoneChangeNotice => 'Telefon raqamni hozircha ilovada oʻzgartirib boʻlmaydi.';

  @override
  String get emailChangeNeedsPassword => 'E-mailni oʻzgartirish uchun joriy parolni kiriting.';

  @override
  String memberSince(String date) {
    return '$date dan beri mijoz';
  }

  @override
  String get avatarCamera => 'Suratga olish';

  @override
  String get avatarGallery => 'Galereyadan tanlash';

  @override
  String get avatarRemove => 'Rasmni olib tashlash';

  @override
  String avatarUploading(String percent) {
    return 'Yuklanmoqda… $percent%';
  }

  @override
  String get avatarFailed => 'Rasm yuklanmadi.';

  @override
  String get avatarUpdated => 'Rasm yangilandi';

  @override
  String get avatarRemoved => 'Rasm olib tashlandi';

  @override
  String get profileSaved => 'Saqlandi';

  @override
  String version(String version) {
    return 'Versiya $version';
  }

  @override
  String get notificationsEmpty => 'Hozircha bildirishnomalar yoʻq';

  @override
  String get notificationsHint => 'Buyurtmangiz holati oʻzgarganda shu yerda koʻrasiz.';

  @override
  String notifFinalPriced(String amount) {
    return 'Yakuniy narx aniqlandi: $amount';
  }

  @override
  String notifStatus(String status) {
    return 'Holat: $status';
  }

  @override
  String notifPaymentReceived(String amount) {
    return 'Toʻlov qabul qilindi: $amount';
  }

  @override
  String get notifUnknown => 'Yangi xabar';

  @override
  String get notificationsMarkAllRead => 'Hammasini oʻqilgan deb belgilash';

  @override
  String get pushInfo =>
      'Push-bildirishnomalarda faqat buyurtma raqami, fabrika nomi va buyurtma holati koʻrsatiladi. Ularni telefon sozlamalarida oʻchirishingiz mumkin; xabarlar ilovadagi “Bildirishnomalar” boʻlimida saqlanib qoladi.';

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

  @override
  String get appSection => 'Ilova';

  @override
  String get notificationsToday => 'Bugun';

  @override
  String get notificationsYesterday => 'Kecha';

  @override
  String get notificationsEarlier => 'Avvalroq';

  @override
  String get loadMore => 'Yana yuklash';

  @override
  String get loading => 'Yuklanmoqda';

  @override
  String get pinNotMoved => 'Belgi hali joyidan siljitilmagan. Xaritani surib, uni manzilingiz ustiga qoʻying.';

  @override
  String get wizardLeaveTitle => 'Buyurtmadan chiqasizmi?';

  @override
  String get wizardLeaveMessage => 'Tanlangan xizmatlar va kiritilgan oʻlchamlar saqlanmaydi.';

  @override
  String get wizardLeave => 'Chiqish';

  @override
  String get wizardStay => 'Qolish';

  @override
  String get orderAction => 'Buyurtma';

  @override
  String pricePerSqmFrom(String price) {
    return '$price / m² dan';
  }

  @override
  String get nearAndCheapFirst => 'Yaqin va arzonlari birinchi';

  @override
  String get cheapFirst => 'Eng arzonlari birinchi';

  @override
  String get allowLocationHint => 'Sizga yaqin korxonalarni koʻrsatishimiz uchun joylashuvga ruxsat bering.';

  @override
  String get enableLocationHint => 'Sizga yaqin korxonalarni koʻrsatishimiz uchun telefonda joylashuvni yoqing.';

  @override
  String get allowLocation => 'Ruxsat berish';

  @override
  String get openSettings => 'Sozlamalarni ochish';

  @override
  String get areaQuestion => 'Gilamni qayerdan olib ketamiz?';

  @override
  String get areaQuestionHint => 'Tumaningizni tanlang: faqat sizga xizmat qiladigan korxonalarni koʻrsatamiz.';

  @override
  String get areaChoose => 'Tumanni tanlash';

  @override
  String get areaChange => 'Oʻzgartirish';

  @override
  String get areaRegion => 'Viloyatni tanlang';

  @override
  String get areaNotOpenYet => 'Hali ochilmagan';

  @override
  String get areaClosedTitle => 'Hududingizda hali ishlamayapmiz';

  @override
  String areaClosedHint(String district) {
    return '$district: xizmat hali yoqilmagan. Ochilganda sizga xabar beramiz.';
  }

  @override
  String get areaTellMe => 'Ochilganda xabar bering';

  @override
  String areaWaiting(String district) {
    return '$district: ochilganda sizga xabar yuboramiz.';
  }

  @override
  String get areaStopWaiting => 'Xabar kerak emas';

  @override
  String get areaChooseOther => 'Boshqa tuman tanlash';

  @override
  String get areaNoCompanies => 'Bu tumanda hozir buyurtma oladigan korxona yoʻq.';

  @override
  String get areaDistrict => 'Tuman yoki shahar';

  @override
  String get areaDistrictRequired => 'Tumanni tanlang';

  @override
  String notifDistrictOpened(String district) {
    return '$district: xizmat ochildi. Buyurtma berishingiz mumkin.';
  }

  @override
  String get errorDistrictNotOpen => 'Bu manzil joylashgan tumanda xizmat hali ochilmagan.';

  @override
  String get errorDistrictNotServed =>
      'Bu korxona manzilingiz joylashgan tumanga xizmat qilmaydi. Boshqa korxona yoki manzilni tanlang.';

  @override
  String get errorDistrictRequired => 'Manzilingizda tuman koʻrsatilmagan. Manzilni tahrirlab, tumanni tanlang.';

  @override
  String get startOrderTitle => 'Korxonani tanlang';

  @override
  String ordersAwaiting(int count) {
    return 'Narx tasdigʻini kutayotgan buyurtmalar: $count';
  }

  @override
  String get signInSubtitle => 'Telefon raqamingizni yozing, SMS orqali kod yuboramiz.';

  @override
  String privacyConsent(String privacy) {
    return 'Davom etsangiz, $privacy shartlariga rozilik bildirasiz.';
  }

  @override
  String get smsCodeTitle => 'SMS kodni kiriting';

  @override
  String smsCodeSent(String phone) {
    return 'Kod $phone raqamiga SMS orqali yuborildi.';
  }

  @override
  String get codeLabel => '6 xonali kod';

  @override
  String smsResendIn(String time) {
    return 'Kodni $time dan keyin qayta soʻrash mumkin.';
  }

  @override
  String get smsNotReceived => 'Kod kelmadimi?';

  @override
  String get smsResend => 'Kodni qayta yuborish';

  @override
  String get smsUnavailable => 'SMS hozircha ishlamayapti. Telegram orqali kiring.';

  @override
  String get smsExpired => 'Kod eskirdi. Yangi kod soʻrang.';

  @override
  String get smsNoCodeCopied => '6 xonali kod nusxalanmagan. SMSdagi kodni nusxalang.';

  @override
  String get nameTitle => 'Tanishib olaylik';

  @override
  String get nameSubtitle => 'Raqamingiz tasdiqlandi. Korxona sizga qanday murojaat qilsin?';

  @override
  String get nameHint => 'Masalan, Dilnoza';

  @override
  String get nameStart => 'Boshlash';

  @override
  String get telegramEnterCode => 'Kodni kiritish';

  @override
  String get telegramOpenFirst => 'Avval Telegramni ochib, botda “Start”ni bosing.';

  @override
  String get confirmPriceBadge => 'Narxni tasdiqlang';

  @override
  String get progressAccepted => 'Qabul qilindi';

  @override
  String get progressWashed => 'Yuvildi';

  @override
  String get finalPriceBannerTitle => 'Yakuniy narx tayyor — tasdiqlang';

  @override
  String get currency => 'soʻm';

  @override
  String get addMore => 'Yana qoʻshish';

  @override
  String extraService(String price) {
    return 'Qoʻshimcha xizmat · $price';
  }

  @override
  String get choose => 'Tanlash';

  @override
  String get estimateNoteMeasured => 'Yakuniy narx korxonada oʻlchangandan keyin aniqlanadi.';

  @override
  String get timelineAwaiting => 'Oʻlchandi — narxni tasdiqlang';

  @override
  String get avatarChange => 'Rasmni oʻzgartirish';

  @override
  String get privacyData =>
      'Biz faqat buyurtma uchun zarur maʼlumotlarni saqlaymiz: ismingiz, telefon raqamingiz, manzillaringiz va buyurtmalaringiz.';

  @override
  String get privacyAddresses =>
      'Manzillaringizni faqat siz koʻrasiz; korxona faqat buyurtmangizga biriktirilgan manzilni koʻradi.';

  @override
  String get privacyKey => 'Kirish kaliti faqat shu qurilmaning himoyalangan xotirasida turadi.';

  @override
  String get privacyNoAds => 'Ilova shaxsiy maʼlumotlaringizni reklama yoki analitika uchun uzatmaydi.';

  @override
  String get reviewQuestion => 'Xizmat sizga yoqdimi?';

  @override
  String get reviewHint => 'Yulduz qoʻying. Bahoyingiz boshqa mijozlarga korxona tanlashda yordam beradi.';

  @override
  String get sendReview => 'Bahoni yuborish';

  @override
  String get reviewThanks => 'Bahoyingiz uchun rahmat!';

  @override
  String get yourReview => 'Sizning bahoyingiz';

  @override
  String get errorAlreadyReviewed => 'Bu buyurtmaga baho qoʻyilgan.';

  @override
  String starsOf(int stars) {
    return '5 yulduzdan $stars tasi';
  }

  @override
  String ratingSemantics(String average, int count) {
    return 'Baho: 5 dan $average, baholaganlar: $count';
  }
}
