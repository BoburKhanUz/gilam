// ignore: unused_import
import 'package:intl/intl.dart' as intl;

import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Russian (`ru`).
class AppLocalizationsRu extends AppLocalizations {
  AppLocalizationsRu([String locale = 'ru']) : super(locale);

  @override
  String get appName => 'GilamGo';

  @override
  String get devBadge => 'DEV';

  @override
  String get retry => 'Повторить';

  @override
  String get cancel => 'Отмена';

  @override
  String get save => 'Сохранить';

  @override
  String get close => 'Закрыть';

  @override
  String get continueAction => 'Продолжить';

  @override
  String get back => 'Назад';

  @override
  String get done => 'Готово';

  @override
  String get edit => 'Изменить';

  @override
  String get delete => 'Удалить';

  @override
  String get yes => 'Да';

  @override
  String get no => 'Нет';

  @override
  String get seeAll => 'Все';

  @override
  String get requiredField => 'Обязательное поле.';

  @override
  String money(String amount) {
    return '$amount сум';
  }

  @override
  String perSqm(String price) {
    return '$price / м²';
  }

  @override
  String perPiece(String price) {
    return '$price / шт.';
  }

  @override
  String get unitSqm => 'м²';

  @override
  String get unitPiece => 'шт.';

  @override
  String get unitMetre => 'м';

  @override
  String lineFormula(String quantity, String unit, String price) {
    return '$quantity $unit × $price';
  }

  @override
  String get errorNetwork => 'Нет подключения к интернету.';

  @override
  String get errorTimeout => 'Сервер не ответил. Попробуйте ещё раз.';

  @override
  String get errorServer => 'Ошибка сервера. Попробуйте позже.';

  @override
  String get errorForbidden => 'Это действие недоступно.';

  @override
  String get errorNotFound => 'Данные не найдены.';

  @override
  String get errorValidation => 'Проверьте введённые данные.';

  @override
  String get errorRateLimited => 'Слишком много попыток. Подождите немного.';

  @override
  String get errorRule => 'Не удалось выполнить действие.';

  @override
  String get errorUnknown => 'Что-то пошло не так.';

  @override
  String get errorFactoryUnavailable => 'Эта служба пока не принимает заказы.';

  @override
  String get errorCustomerBlocked => 'Оформление заказа пока недоступно.';

  @override
  String errorDetail(String detail) {
    return 'Подробности: $detail';
  }

  @override
  String get sessionExpired => 'Сеанс истёк. Войдите снова.';

  @override
  String get accountSuspended => 'Ваш аккаунт заблокирован.';

  @override
  String get accountForAdminPanel =>
      'Этот аккаунт — для панели администратора. Войдите в приложение с аккаунтом клиента.';

  @override
  String get accountForOrganizationApp =>
      'Этот аккаунт — для приложения предприятия. Войдите в приложение с аккаунтом клиента.';

  @override
  String get offlineBanner => 'Нет интернета — данные могут быть устаревшими.';

  @override
  String get offlineAction => 'Для этого действия нужен интернет.';

  @override
  String get configErrorTitle => 'Приложение настроено неверно';

  @override
  String get welcomeTitle => 'Удобный способ почистить ваши ковры';

  @override
  String get welcomeSubtitle => 'Найдите чистку ковров рядом, узнайте цену заранее и следите за заказом.';

  @override
  String get signIn => 'Войти';

  @override
  String get phone => 'Номер телефона';

  @override
  String get email => 'E-mail';

  @override
  String get emailOptional => 'E-mail (необязательно)';

  @override
  String get password => 'Пароль';

  @override
  String get passwordConfirm => 'Повторите пароль';

  @override
  String get name => 'Имя';

  @override
  String get loginWithEmail => 'Войти по e-mail';

  @override
  String get loginWithPhone => 'Войти по номеру телефона';

  @override
  String get phoneHint => 'XX XXX XX XX';

  @override
  String get unreadLabel => 'Новое';

  @override
  String get phoneInvalid => 'Введите номер полностью: +998 XX XXX XX XX';

  @override
  String get passwordRules => 'Минимум 8 символов, буквы и цифры.';

  @override
  String get passwordsDontMatch => 'Пароли не совпадают.';

  @override
  String get nameRequired => 'Введите имя.';

  @override
  String get orDivider => 'или';

  @override
  String get telegramSignIn => 'Войти через Telegram';

  @override
  String get telegramStepStart => 'Нажмите «Start» в боте';

  @override
  String get telegramStepStartHint => 'Кнопка ниже откроет бота GilamGo';

  @override
  String get telegramStepPhone => 'Отправьте свой номер';

  @override
  String get telegramStepPhoneHint => 'Бот покажет кнопку «Отправить номер»';

  @override
  String get telegramStepCode => 'Скопируйте код и вернитесь в приложение';

  @override
  String get telegramStepCodeHint => 'Код из 6 цифр придёт сразу';

  @override
  String get telegramOpen => 'Открыть Telegram';

  @override
  String get telegramOpenAgain => 'Открыть Telegram снова';

  @override
  String get telegramCodeTitle => 'Введите код';

  @override
  String get telegramCodeHint => 'Введите код из 6 цифр, который прислал бот GilamGo.';

  @override
  String get telegramConfirm => 'Подтвердить';

  @override
  String get telegramPasteCode => 'Вставить скопированный код';

  @override
  String get telegramNoCodeCopied => 'Код из 6 цифр не скопирован. Нажмите «Скопировать код» в боте.';

  @override
  String get telegramCodeWrong => 'Код неверный или устарел. Проверьте и введите снова.';

  @override
  String get telegramNoCode => 'Код не пришёл? Нажмите «Старт» в боте ещё раз.';

  @override
  String get telegramNotOpened => 'Не удалось открыть Telegram. Проверьте, что он установлен.';

  @override
  String get telegramExpired => 'Время входа истекло. Откройте Telegram и начните снова.';

  @override
  String get telegramUnavailable => 'Вход через Telegram сейчас не работает. Войдите по коду из SMS.';

  @override
  String get navHome => 'Главная';

  @override
  String get navFactories => 'Компании';

  @override
  String get navOrders => 'Заказы';

  @override
  String get navNotifications => 'Уведомления';

  @override
  String get navNotificationsTab => 'События';

  @override
  String get closeWizard => 'Закрыть заказ';

  @override
  String get navProfile => 'Профиль';

  @override
  String homeGreeting(String name) {
    return 'Здравствуйте, $name';
  }

  @override
  String get homeHeadline => 'Удобный способ почистить ваши ковры';

  @override
  String get placeOrder => 'Оформить заказ';

  @override
  String get nearbyServices => 'Компании рядом';

  @override
  String get popularServices => 'Компании';

  @override
  String get activeOrder => 'Активный заказ';

  @override
  String get viewOrder => 'Открыть заказ';

  @override
  String get recentOrders => 'Последние заказы';

  @override
  String get noOrdersYet => 'Заказов пока нет';

  @override
  String get noOrdersHint => 'Оформите первый заказ — мы сами заберём ковры.';

  @override
  String get searchFactories => 'Название, город или район';

  @override
  String get nearby => 'Рядом';

  @override
  String get allFactories => 'Все компании';

  @override
  String get listView => 'Список';

  @override
  String get mapView => 'Карта';

  @override
  String get useMyLocation => 'Определить моё местоположение';

  @override
  String get locationDenied => 'Нет доступа к местоположению. Выберите из списка.';

  @override
  String get locationUnavailable => 'Не удалось определить местоположение.';

  @override
  String get noFactories => 'Ничего не найдено';

  @override
  String get noFactoriesHint => 'Попробуйте другой запрос.';

  @override
  String get noNearbyFactories => 'Рядом ничего не найдено.';

  @override
  String get openNow => 'Сейчас открыто';

  @override
  String get closedNow => 'Сейчас закрыто';

  @override
  String get hoursUnknown => 'Часы работы не указаны';

  @override
  String distanceKm(String km) {
    return '$km км';
  }

  @override
  String get pickupAvailable => 'Забор';

  @override
  String get deliveryAvailable => 'Доставка';

  @override
  String minimumOrder(String amount) {
    return 'Минимальный заказ: $amount';
  }

  @override
  String get notAcceptingOrders => 'Пока не принимает заказы';

  @override
  String get services => 'Услуги и цены';

  @override
  String get workingHours => 'Часы работы';

  @override
  String get contacts => 'Контакты';

  @override
  String get call => 'Позвонить';

  @override
  String get dayOff => 'Выходной';

  @override
  String get weekday1 => 'Понедельник';

  @override
  String get weekday2 => 'Вторник';

  @override
  String get weekday3 => 'Среда';

  @override
  String get weekday4 => 'Четверг';

  @override
  String get weekday5 => 'Пятница';

  @override
  String get weekday6 => 'Суббота';

  @override
  String get weekday7 => 'Воскресенье';

  @override
  String get servicesMain => 'Чистка';

  @override
  String get servicesExtra => 'Дополнительные услуги';

  @override
  String get servicesDelivery => 'Забор и доставка';

  @override
  String get fulfilmentOffered => 'Забор и доставка';

  @override
  String get noServices => 'Услуги пока не добавлены.';

  @override
  String get statusPending => 'Ожидает';

  @override
  String get statusAccepted => 'Принят';

  @override
  String get statusRejected => 'Отклонён';

  @override
  String get statusPickup => 'Забираем ковры';

  @override
  String get statusReceived => 'На фабрике';

  @override
  String get statusMeasuring => 'Измерение';

  @override
  String get statusWashing => 'Стирка';

  @override
  String get statusDrying => 'Сушка';

  @override
  String get statusReady => 'Готов';

  @override
  String get statusDelivering => 'Доставляется';

  @override
  String get statusCompleted => 'Завершён';

  @override
  String get statusCancelled => 'Отменён';

  @override
  String get statusUnknown => 'Статус обновлён';

  @override
  String get awaitingConfirmation => 'Ожидает подтверждения цены';

  @override
  String get priceConfirmed => 'Цена подтверждена';

  @override
  String get finalPriced => 'Итоговая цена определена';

  @override
  String get paymentUnpaid => 'Не оплачен';

  @override
  String get paymentPartial => 'Частично оплачен';

  @override
  String get paymentPaid => 'Оплачен';

  @override
  String get paymentOverpaid => 'Переплата';

  @override
  String get paymentTitle => 'Оплата';

  @override
  String get payableTotal => 'К оплате';

  @override
  String get paidAmount => 'Оплачено';

  @override
  String get remainingAmount => 'Осталось';

  @override
  String get creditAmount => 'К возврату';

  @override
  String get paymentNote => 'Оплата принимается фабрикой (наличные или карта).';

  @override
  String get ordersActive => 'Активные';

  @override
  String get ordersHistory => 'История';

  @override
  String get noActiveOrders => 'Нет активных заказов';

  @override
  String get noClosedOrders => 'Нет завершённых заказов';

  @override
  String orderTitle(String number) {
    return 'Заказ $number';
  }

  @override
  String get timeline => 'Статус заказа';

  @override
  String get orderItems => 'Услуги';

  @override
  String estimatedSize(String size) {
    return 'Примерно: $size';
  }

  @override
  String get finalSize => 'Итоговый размер';

  @override
  String get subtotalCleaning => 'Чистка';

  @override
  String get additionalServices => 'Дополнительные услуги';

  @override
  String get deliveryCharge => 'Забор / доставка';

  @override
  String get discount => 'Скидка';

  @override
  String get minimumTopUp => 'Доплата до минимального заказа';

  @override
  String get minimumOrderLabel => 'Минимальный заказ';

  @override
  String get orderValue => 'Стоимость заказа';

  @override
  String get total => 'Итого';

  @override
  String get estimatedPrice => 'Примерная цена';

  @override
  String get finalPrice => 'Итоговая цена';

  @override
  String get difference => 'Разница';

  @override
  String get estimateNote => 'Итоговая цена определяется после замера.';

  @override
  String get pickupAddress => 'Адрес забора';

  @override
  String get deliveryAddress => 'Адрес доставки';

  @override
  String get selfDropoffLabel => 'Вы сами привозите и забираете ковры';

  @override
  String get yourNote => 'Ваш комментарий';

  @override
  String get cancelOrder => 'Отменить заказ';

  @override
  String get callFactory => 'Позвонить на фабрику';

  @override
  String get cancelReason => 'Причина отмены';

  @override
  String get reasonHint => 'Кратко опишите причину';

  @override
  String get reasonTooShort => 'Минимум 3 символа.';

  @override
  String cancellationReason(String reason) {
    return 'Причина: $reason';
  }

  @override
  String get orderCancelled => 'Заказ отменён';

  @override
  String createdAtLabel(String date) {
    return 'Создан: $date';
  }

  @override
  String get cannotCancelHint => 'Чтобы отменить, позвоните на фабрику.';

  @override
  String get finalPriceExplain => 'Ваши ковры измерены. После подтверждения начнётся стирка.';

  @override
  String get confirmPrice => 'Подтвердить цену';

  @override
  String get declinePrice => 'Отказаться';

  @override
  String confirmPriceQuestion(String amount) {
    return 'Итоговая цена $amount. Подтверждаете?';
  }

  @override
  String get declineTitle => 'Отказ от цены';

  @override
  String get declineExplain => 'Если откажетесь, заказ будет отменён. Фабрика свяжется с вами насчёт возврата ковров.';

  @override
  String get priceConfirmedToast => 'Цена подтверждена. Стирка скоро начнётся.';

  @override
  String get wizardTitle => 'Новый заказ';

  @override
  String get stepServices => 'Услуги';

  @override
  String get stepFulfilment => 'Забор и доставка';

  @override
  String get stepReview => 'Подтверждение';

  @override
  String get addService => 'Добавить';

  @override
  String get length => 'Длина';

  @override
  String get width => 'Ширина';

  @override
  String get area => 'Площадь';

  @override
  String get quantity => 'Количество';

  @override
  String get removeLine => 'Убрать';

  @override
  String get needMainService => 'Выберите хотя бы одну услугу чистки.';

  @override
  String get sizeInvalid => 'Введите в метрах, например 3.60';

  @override
  String get quantityInvalid => 'Введите целое число.';

  @override
  String get fulfilmentTitle => 'Как передадите ковры?';

  @override
  String get pickupOption => 'Забрать из дома';

  @override
  String get pickupOptionHint => 'Фабрика заберёт ковры у вас дома';

  @override
  String get deliveryOption => 'Доставить домой';

  @override
  String get deliveryOptionHint => 'Готовые ковры привезут вам домой';

  @override
  String get fulfilmentNotOffered => 'Эта фабрика не забирает и не доставляет — ковры нужно привезти самим.';

  @override
  String get chooseAddress => 'Выберите адрес';

  @override
  String get addAddress => 'Добавить адрес';

  @override
  String get deliveryChargeNote => 'Стоимость забора / доставки фабрики включается в расчёт.';

  @override
  String get noteToFactory => 'Комментарий для фабрики (необязательно)';

  @override
  String get orderPlaced => 'Заказ отправлен!';

  @override
  String get orderPlacedExplain => 'Фабрика рассмотрит заказ. Следите за статусом здесь.';

  @override
  String get estimateUpdating => 'Считаем…';

  @override
  String get estimateTitle => 'Предварительный расчёт';

  @override
  String get estimateUnavailable => 'Пока не удалось посчитать.';

  @override
  String get estimateEmpty => 'Добавьте услугу — цена посчитается здесь.';

  @override
  String get chooseFactoryFirst => 'Сначала выберите фабрику.';

  @override
  String get addresses => 'Адреса';

  @override
  String get addressNew => 'Новый адрес';

  @override
  String get addressEdit => 'Изменить адрес';

  @override
  String get addressTitle => 'Название';

  @override
  String get titleHome => 'Дом';

  @override
  String get titleWork => 'Работа';

  @override
  String get titleOther => 'Другое';

  @override
  String get addressLine => 'Адрес';

  @override
  String get addressLineHint => 'Город, район, улица, дом';

  @override
  String get apartment => 'Квартира';

  @override
  String get entrance => 'Подъезд';

  @override
  String get floor => 'Этаж';

  @override
  String get deliveryNotes => 'Комментарий для курьера';

  @override
  String get pickOnMap => 'Отметьте на карте';

  @override
  String get mapHint => 'Двигайте карту — метка в центре';

  @override
  String get defaultBadge => 'Основной';

  @override
  String get makeDefault => 'Сделать основным';

  @override
  String get deleteAddress => 'Удалить адрес';

  @override
  String get deleteAddressConfirm => 'Удалить этот адрес? В прошлых заказах адрес сохранится.';

  @override
  String get noAddresses => 'Адресов нет';

  @override
  String get noAddressesHint => 'Добавьте адрес для забора или доставки.';

  @override
  String get addressSaved => 'Адрес сохранён';

  @override
  String get addressDeleted => 'Адрес удалён';

  @override
  String get editProfile => 'Редактировать профиль';

  @override
  String get firstName => 'Имя';

  @override
  String get lastName => 'Фамилия';

  @override
  String get displayName => 'Отображаемое имя';

  @override
  String get language => 'Язык';

  @override
  String get languageUz => 'Oʻzbekcha';

  @override
  String get languageRu => 'Русский';

  @override
  String get privacy => 'Конфиденциальность';

  @override
  String get account => 'Аккаунт';

  @override
  String get changePassword => 'Изменить пароль';

  @override
  String get currentPassword => 'Текущий пароль';

  @override
  String get newPassword => 'Новый пароль';

  @override
  String get passwordChanged => 'Пароль изменён. На других устройствах выполнен выход.';

  @override
  String get logout => 'Выйти';

  @override
  String get logoutConfirm => 'Выйти из аккаунта?';

  @override
  String get phoneVerified => 'Подтверждён';

  @override
  String get phoneNotVerified => 'Не подтверждён';

  @override
  String get phoneChangeNotice => 'Сменить номер в приложении пока нельзя.';

  @override
  String get emailChangeNeedsPassword => 'Чтобы изменить e-mail, введите текущий пароль.';

  @override
  String memberSince(String date) {
    return 'Клиент с $date';
  }

  @override
  String get avatarCamera => 'Сделать фото';

  @override
  String get avatarGallery => 'Выбрать из галереи';

  @override
  String get avatarRemove => 'Удалить фото';

  @override
  String avatarUploading(String percent) {
    return 'Загрузка… $percent%';
  }

  @override
  String get avatarFailed => 'Фото не загрузилось.';

  @override
  String get avatarUpdated => 'Фото обновлено';

  @override
  String get avatarRemoved => 'Фото удалено';

  @override
  String get profileSaved => 'Сохранено';

  @override
  String version(String version) {
    return 'Версия $version';
  }

  @override
  String get notificationsEmpty => 'Уведомлений пока нет';

  @override
  String get notificationsHint => 'Здесь появятся изменения статуса ваших заказов.';

  @override
  String notifFinalPriced(String amount) {
    return 'Итоговая цена определена: $amount';
  }

  @override
  String notifStatus(String status) {
    return 'Статус: $status';
  }

  @override
  String notifPaymentReceived(String amount) {
    return 'Оплата получена: $amount';
  }

  @override
  String get notifUnknown => 'Новое уведомление';

  @override
  String get notificationsMarkAllRead => 'Отметить все как прочитанные';

  @override
  String get pushInfo =>
      'Push-уведомления показывают только номер заказа, название фабрики и статус заказа. Их можно отключить в настройках телефона; уведомления останутся в разделе «Уведомления» приложения.';

  @override
  String get errorTimeoutSafeRetry =>
      'Сервер не ответил. Данные могли сохраниться — повторная отправка безопасна: дубликата не будет.';

  @override
  String get errorStorageUnavailable =>
      'Файловое хранилище временно недоступно. Ничего не сохранено — попробуйте чуть позже.';

  @override
  String get errorServiceUnavailable => 'Сервис временно недоступен. Попробуйте чуть позже.';

  @override
  String get errorStillProcessing => 'Запрос ещё выполняется. Повторите через несколько секунд — дубликата не будет.';

  @override
  String get appSection => 'Приложение';

  @override
  String get notificationsToday => 'Сегодня';

  @override
  String get notificationsYesterday => 'Вчера';

  @override
  String get notificationsEarlier => 'Ранее';

  @override
  String get loadMore => 'Загрузить ещё';

  @override
  String get loading => 'Загрузка';

  @override
  String get pinNotMoved => 'Метка ещё не сдвинута. Передвиньте карту, чтобы метка встала на ваш адрес.';

  @override
  String get wizardLeaveTitle => 'Выйти из заказа?';

  @override
  String get wizardLeaveMessage => 'Выбранные услуги и введённые размеры не сохранятся.';

  @override
  String get wizardLeave => 'Выйти';

  @override
  String get wizardStay => 'Остаться';

  @override
  String get orderAction => 'Заказать';

  @override
  String pricePerSqmFrom(String price) {
    return 'от $price / м²';
  }

  @override
  String get nearAndCheapFirst => 'Сначала близкие и недорогие';

  @override
  String get cheapFirst => 'Сначала самые недорогие';

  @override
  String get allowLocationHint => 'Разрешите доступ к местоположению, чтобы мы показали компании рядом с вами.';

  @override
  String get enableLocationHint =>
      'Включите определение местоположения на телефоне, чтобы мы показали компании рядом с вами.';

  @override
  String get allowLocation => 'Разрешить';

  @override
  String get openSettings => 'Открыть настройки';

  @override
  String get areaQuestion => 'Откуда забрать ковёр?';

  @override
  String get areaQuestionHint => 'Выберите район: покажем только компании, которые работают у вас.';

  @override
  String get areaChoose => 'Выбрать район';

  @override
  String get areaChange => 'Изменить';

  @override
  String get areaRegion => 'Выберите область';

  @override
  String get areaNotOpenYet => 'Ещё не открыт';

  @override
  String get areaClosedTitle => 'Мы ещё не работаем в вашем районе';

  @override
  String areaClosedHint(String district) {
    return '$district: сервис пока не запущен. Сообщим вам, когда откроемся.';
  }

  @override
  String get areaTellMe => 'Сообщить об открытии';

  @override
  String areaWaiting(String district) {
    return '$district: пришлём сообщение, когда откроемся.';
  }

  @override
  String get areaStopWaiting => 'Не сообщать';

  @override
  String get areaChooseOther => 'Выбрать другой район';

  @override
  String get areaNoCompanies => 'В этом районе сейчас нет компаний, принимающих заказы.';

  @override
  String get areaDistrict => 'Район или город';

  @override
  String get areaDistrictRequired => 'Выберите район';

  @override
  String notifDistrictOpened(String district) {
    return '$district: сервис открыт. Можно оформить заказ.';
  }

  @override
  String get errorDistrictNotOpen => 'В районе этого адреса сервис ещё не открыт.';

  @override
  String get errorDistrictNotServed =>
      'Эта компания не обслуживает район вашего адреса. Выберите другую компанию или адрес.';

  @override
  String get errorDistrictRequired => 'В адресе не указан район. Измените адрес и выберите район.';

  @override
  String get startOrderTitle => 'Выберите компанию';

  @override
  String ordersAwaiting(int count) {
    return 'Заказов ждут подтверждения цены: $count';
  }

  @override
  String get signInSubtitle => 'Введите номер телефона, мы отправим код по SMS.';

  @override
  String privacyConsent(String privacy) {
    return 'Продолжая, вы принимаете условия раздела «$privacy».';
  }

  @override
  String get smsCodeTitle => 'Введите код из SMS';

  @override
  String smsCodeSent(String phone) {
    return 'Код отправлен по SMS на номер $phone.';
  }

  @override
  String get codeLabel => 'Код из 6 цифр';

  @override
  String smsResendIn(String time) {
    return 'Запросить код снова можно через $time.';
  }

  @override
  String get smsNotReceived => 'Код не пришёл?';

  @override
  String get smsResend => 'Отправить код снова';

  @override
  String get smsUnavailable => 'SMS сейчас не работает. Войдите через Telegram.';

  @override
  String get smsExpired => 'Код устарел. Запросите новый.';

  @override
  String get smsNoCodeCopied => 'Код из 6 цифр не скопирован. Скопируйте код из SMS.';

  @override
  String get nameTitle => 'Давайте знакомиться';

  @override
  String get nameSubtitle => 'Номер подтверждён. Как предприятию к вам обращаться?';

  @override
  String get nameHint => 'Например, Дильноза';

  @override
  String get nameStart => 'Начать';

  @override
  String get telegramEnterCode => 'Ввести код';

  @override
  String get telegramOpenFirst => 'Сначала откройте Telegram и нажмите «Старт» в боте.';

  @override
  String get confirmPriceBadge => 'Подтвердите цену';

  @override
  String get progressAccepted => 'Принят';

  @override
  String get progressWashed => 'Постирали';

  @override
  String get finalPriceBannerTitle => 'Итоговая цена готова — подтвердите';

  @override
  String get currency => 'сум';

  @override
  String get addMore => 'Добавить ещё';

  @override
  String extraService(String price) {
    return 'Доп. услуга · $price';
  }

  @override
  String get choose => 'Выбрать';

  @override
  String get estimateNoteMeasured => 'Итоговая цена определяется после замера на фабрике.';

  @override
  String get timelineAwaiting => 'Измерено — подтвердите цену';

  @override
  String get avatarChange => 'Изменить фото';

  @override
  String get privacyData => 'Мы храним только данные, нужные для заказа: имя, номер телефона, адреса и заказы.';

  @override
  String get privacyAddresses => 'Ваши адреса видите только вы; фабрика видит лишь адрес, указанный в её заказе.';

  @override
  String get privacyKey => 'Ключ входа хранится только в защищённом хранилище этого устройства.';

  @override
  String get privacyNoAds => 'Приложение не передаёт личные данные для рекламы или аналитики.';

  @override
  String get reviewQuestion => 'Вам понравилась услуга?';

  @override
  String get reviewHint => 'Поставьте звёзды. Ваша оценка поможет другим клиентам выбрать компанию.';

  @override
  String get sendReview => 'Отправить оценку';

  @override
  String get reviewThanks => 'Спасибо за оценку!';

  @override
  String get yourReview => 'Ваша оценка';

  @override
  String get errorAlreadyReviewed => 'Этот заказ уже оценён.';

  @override
  String starsOf(int stars) {
    return 'Звёзд: $stars из 5';
  }

  @override
  String ratingSemantics(String average, int count) {
    return 'Оценка: $average из 5, оценок: $count';
  }
}
