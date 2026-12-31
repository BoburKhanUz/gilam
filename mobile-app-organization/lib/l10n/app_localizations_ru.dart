// ignore: unused_import
import 'package:intl/intl.dart' as intl;

import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Russian (`ru`).
class AppLocalizationsRu extends AppLocalizations {
  AppLocalizationsRu([String locale = 'ru']) : super(locale);

  @override
  String get appName => 'Ковры: предприятие';

  @override
  String get devBadge => 'DEV';

  @override
  String get configErrorTitle => 'Неверная конфигурация приложения';

  @override
  String get loading => 'Загрузка…';

  @override
  String get retry => 'Повторить';

  @override
  String get save => 'Сохранить';

  @override
  String get saved => 'Сохранено';

  @override
  String get back => 'Назад';

  @override
  String get edit => 'Изменить';

  @override
  String get delete => 'Удалить';

  @override
  String get clear => 'Очистить';

  @override
  String get seeAll => 'Все';

  @override
  String get loadMore => 'Загрузить ещё';

  @override
  String get optional => 'Необязательно';

  @override
  String get none => 'Нет';

  @override
  String get never => 'Никогда';

  @override
  String get copied => 'Скопировано';

  @override
  String get requiredField => 'Обязательное поле.';

  @override
  String get currency => 'сум';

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
  String get unitFixed => 'Фиксированная цена';

  @override
  String get amount => 'Сумма';

  @override
  String get amountInvalid => 'Введите сумму в целых сумах.';

  @override
  String get price => 'Цена';

  @override
  String get description => 'Описание';

  @override
  String get email => 'Эл. почта';

  @override
  String get emailInvalid => 'Неверный адрес эл. почты.';

  @override
  String get phone => 'Номер телефона';

  @override
  String get phoneHint => 'XX XXX XX XX';

  @override
  String get phoneInvalid => 'Введите номер полностью: +998 XX XXX XX XX';

  @override
  String get address => 'Адрес';

  @override
  String get fullName => 'Имя и фамилия';

  @override
  String get firstName => 'Имя';

  @override
  String get lastName => 'Фамилия';

  @override
  String get nameTooShort => 'Не менее 2 букв.';

  @override
  String get reason => 'Причина';

  @override
  String get today => 'Сегодня';

  @override
  String get last7Days => '7 дней';

  @override
  String get last30Days => '30 дней';

  @override
  String get allTime => 'За всё время';

  @override
  String get active => 'Активна';

  @override
  String get inactive => 'Неактивна';

  @override
  String get activate => 'Включить';

  @override
  String get deactivate => 'Отключить';

  @override
  String get current => 'текущая';

  @override
  String get offlineBanner => 'Нет интернета — данные могут быть устаревшими. Действия доступны при подключении.';

  @override
  String get errorNetwork => 'Нет подключения к интернету.';

  @override
  String get errorTimeout => 'Сервер не ответил. Попробуйте ещё раз.';

  @override
  String get errorServer => 'Ошибка сервера. Попробуйте позже.';

  @override
  String get errorForbidden => 'У вас нет прав на это действие.';

  @override
  String get errorNotFound => 'Данные не найдены.';

  @override
  String get errorValidation => 'Проверьте введённые данные.';

  @override
  String get errorRule => 'Не удалось выполнить действие.';

  @override
  String get errorRateLimited => 'Слишком много попыток. Подождите немного.';

  @override
  String get errorUnknown => 'Что-то пошло не так.';

  @override
  String get errorCustomerBlocked => 'Клиент заблокирован — новые заказы не принимаются.';

  @override
  String get sessionExpired => 'Сеанс истёк. Войдите снова.';

  @override
  String get invalidCredentials => 'Неверный номер телефона или пароль.';

  @override
  String get accountNoAccess =>
      'Приложение для сотрудников предприятия. У вашего аккаунта нет активного доступа — обратитесь к владельцу.';

  @override
  String get accountForAdminPanel =>
      'Этот аккаунт — для панели администратора. Войдите в приложение с аккаунтом сотрудника предприятия.';

  @override
  String get signInTitle => 'Вход для предприятия';

  @override
  String get signInSubtitle => 'Войдите как владелец или сотрудник предприятия.';

  @override
  String get password => 'Пароль';

  @override
  String get signIn => 'Войти';

  @override
  String get loginWithEmail => 'Войти по эл. почте';

  @override
  String get loginWithPhone => 'Войти по номеру телефона';

  @override
  String get forgotPasswordHint => 'Забыли пароль? Владелец предприятия установит новый.';

  @override
  String get navHome => 'Главная';

  @override
  String get navOrders => 'Заказы';

  @override
  String get navCustomers => 'Клиенты';

  @override
  String get navPayments => 'Оплаты';

  @override
  String get navMore => 'Ещё';

  @override
  String get roleOwner => 'Владелец';

  @override
  String get roleEmployee => 'Сотрудник';

  @override
  String get actorCustomer => 'Клиент';

  @override
  String get factorySuspended => 'Работа предприятия приостановлена. Обратитесь к администрации платформы.';

  @override
  String get noPermissionsTitle => 'Доступ ещё не выдан';

  @override
  String get noPermissionsHint => 'Обратитесь к владельцу — он выдаст нужные права.';

  @override
  String get workQueue => 'Работа на сегодня';

  @override
  String get workQueueEmpty => 'Сейчас нет ожидающих задач';

  @override
  String get byStatus => 'По статусам';

  @override
  String get newOrder => 'Новый заказ';

  @override
  String get newCustomer => 'Новый клиент';

  @override
  String get cashCollected => 'Получено денег';

  @override
  String get netCash => 'Чистое поступление';

  @override
  String get receivables => 'Долги клиентов';

  @override
  String ordersWithBalance(int count) {
    return '$count заказ(ов)';
  }

  @override
  String get report => 'Отчёт';

  @override
  String get attentionNeedsAcceptance => 'Ждут принятия';

  @override
  String get attentionNeedsMeasurement => 'Нужно измерить';

  @override
  String get attentionAwaitingConfirmation => 'Ждут подтверждения клиента';

  @override
  String get attentionReadyToWash => 'Готовы к стирке';

  @override
  String get attentionReadyForDelivery => 'Готовы к доставке';

  @override
  String get attentionReadyForCollection => 'Ждут самовывоза';

  @override
  String get attentionOutstanding => 'Ожидают оплаты';

  @override
  String get statusPending => 'Новый';

  @override
  String get statusAccepted => 'Принят';

  @override
  String get statusRejected => 'Отклонён';

  @override
  String get statusPickup => 'Забираем ковры';

  @override
  String get statusReceived => 'На предприятии';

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
  String get statusUnknown => 'Неизвестный статус';

  @override
  String get advancePickup => 'Выехали за коврами';

  @override
  String get advanceReceived => 'Ковры на предприятии';

  @override
  String get advanceMeasuring => 'Начать измерение';

  @override
  String get advanceWashing => 'Начать стирку';

  @override
  String get advanceDrying => 'На сушку';

  @override
  String get advanceReady => 'Отметить готовым';

  @override
  String get advanceDelivering => 'Отправить в доставку';

  @override
  String get advanceCompleted => 'Выдан — завершить';

  @override
  String statusChanged(String status) {
    return 'Статус: $status';
  }

  @override
  String workflowProgress(int step, int total, String status) {
    return 'Этап $step из $total: $status';
  }

  @override
  String get paymentUnpaid => 'Не оплачен';

  @override
  String get paymentPartial => 'Частично оплачен';

  @override
  String get paymentPaid => 'Оплачен';

  @override
  String get paymentOverpaid => 'Переплата';

  @override
  String get methodCash => 'Наличные';

  @override
  String get methodCard => 'Карта';

  @override
  String get methodBankTransfer => 'Банковский перевод';

  @override
  String get methodOnline => 'Онлайн';

  @override
  String get kindMain => 'Основная услуга';

  @override
  String get kindAdditional => 'Доп. услуга';

  @override
  String get kindDelivery => 'Доставка';

  @override
  String get searchOrdersHint => 'Номер, имя клиента или телефон';

  @override
  String get filters => 'Фильтры';

  @override
  String get filterWorkQueue => 'Очередь работ';

  @override
  String get filterStatus => 'Статус';

  @override
  String get filterPayment => 'Оплата';

  @override
  String get resetFilters => 'Сбросить';

  @override
  String get showResults => 'Показать';

  @override
  String get ordersEmpty => 'Заказов пока нет';

  @override
  String get ordersNoMatch => 'Подходящих заказов нет';

  @override
  String get ordersNoMatchHint => 'Измените поиск или фильтры.';

  @override
  String get sourceApp => 'Из приложения';

  @override
  String get sourceManual => 'Создан на предприятии';

  @override
  String get estimateShort => 'Оценка';

  @override
  String get finalShort => 'Итог';

  @override
  String remainingAmount(String amount) {
    return 'Остаток: $amount';
  }

  @override
  String get order => 'Заказ';

  @override
  String get copyNumber => 'Копировать номер';

  @override
  String get withPickup => 'С забором';

  @override
  String get withDelivery => 'С доставкой';

  @override
  String get awaitingCustomer => 'Ожидает подтверждения клиента';

  @override
  String get awaitingCustomerHint => 'Итоговая цена отправлена клиенту. Стирка начнётся после его подтверждения.';

  @override
  String get noActionsForYou => 'Сейчас у вас нет доступных действий по этому заказу.';

  @override
  String get accept => 'Принять';

  @override
  String get reject => 'Отклонить';

  @override
  String get rejectOrder => 'Отклонить заказ';

  @override
  String get cancelOrder => 'Отменить заказ';

  @override
  String get reasonVisibleToCustomer => 'Причину увидит клиент.';

  @override
  String get orderAccepted => 'Заказ принят';

  @override
  String get orderRejected => 'Заказ отклонён';

  @override
  String get orderCancelled => 'Заказ отменён';

  @override
  String get finalize => 'Рассчитать итоговую цену';

  @override
  String get finalizeTitle => 'Рассчитать итоговую цену?';

  @override
  String get finalizeMessage =>
      'Итоговая цена будет рассчитана по замерам и отправлена клиенту на подтверждение. После этого замеры менять нельзя.';

  @override
  String get finalPriceReady => 'Итоговая цена рассчитана';

  @override
  String get confirmOnBehalf => 'Подтвердить за клиента';

  @override
  String get confirmOnBehalfTitle => 'Клиент подтвердил цену?';

  @override
  String get confirmOnBehalfMessage => 'Продолжайте, если клиент подтвердил итоговую цену (например, по телефону).';

  @override
  String get finalPriceConfirmed => 'Итоговая цена подтверждена';

  @override
  String get recordPayment => 'Принять оплату';

  @override
  String get paymentRecorded => 'Оплата принята';

  @override
  String get finalPrice => 'Итоговая цена';

  @override
  String get estimate => 'Предварительная цена';

  @override
  String get difference => 'Разница';

  @override
  String confirmedAt(String date) {
    return 'Подтверждено: $date';
  }

  @override
  String get customer => 'Клиент';

  @override
  String get customerRegistered => 'Пользователь приложения';

  @override
  String get customerWalkIn => 'Клиент предприятия';

  @override
  String get customerBlocked => 'Заблокирован';

  @override
  String get callCustomer => 'Позвонить клиенту';

  @override
  String get items => 'Ковры и услуги';

  @override
  String get addItem => 'Добавить';

  @override
  String get itemAdded => 'Добавлено';

  @override
  String get measured => 'По замеру';

  @override
  String get notMeasured => 'Ещё не измерено';

  @override
  String get measure => 'Измерить';

  @override
  String get remeasure => 'Перемерить';

  @override
  String get measureItem => 'Замер';

  @override
  String get length => 'Длина';

  @override
  String get width => 'Ширина';

  @override
  String get quantity => 'Количество';

  @override
  String get sideInvalid => 'Например: 3,5';

  @override
  String get quantityInvalid => 'Введите целое число.';

  @override
  String get measurementServerNote => 'Площадь и сумму рассчитает сервер.';

  @override
  String get saveMeasurement => 'Сохранить замер';

  @override
  String get measurementSaved => 'Замер сохранён';

  @override
  String get moneySection => 'Расчёт';

  @override
  String get subtotal => 'Услуги';

  @override
  String get extras => 'Доп. услуги';

  @override
  String get deliveryCharge => 'Забор / доставка';

  @override
  String get discount => 'Скидка';

  @override
  String get discountHint => 'Только до итоговой цены.';

  @override
  String get discountFixed => 'Сумма';

  @override
  String get discountPercent => 'Процент';

  @override
  String get discountValue => 'Размер скидки';

  @override
  String get removeDiscount => 'Убрать скидку';

  @override
  String get minimumAdjustment => 'До минимального заказа';

  @override
  String get payable => 'К оплате';

  @override
  String get paid => 'Оплачено';

  @override
  String get remaining => 'Остаток';

  @override
  String get credit => 'Переплата';

  @override
  String get creditHint =>
      'Верните переплату клиенту кнопкой «Возврат»; на другие заказы она автоматически не переносится.';

  @override
  String get payments => 'Оплаты';

  @override
  String get details => 'Подробности';

  @override
  String get pickupAddress => 'Адрес забора';

  @override
  String get deliveryAddress => 'Адрес доставки';

  @override
  String get customerNote => 'Комментарий клиента';

  @override
  String get internalNote => 'Внутренняя заметка';

  @override
  String get internalNoteHint => 'Видят только сотрудники предприятия.';

  @override
  String get timeline => 'История';

  @override
  String get eventCreated => 'Заказ создан';

  @override
  String get eventFinalPriced => 'Итоговая цена рассчитана';

  @override
  String get eventFinalConfirmed => 'Итоговая цена подтверждена';

  @override
  String get eventFinalDeclined => 'Клиент отказался от итоговой цены';

  @override
  String get paymentAmountHint => 'Не больше остатка.';

  @override
  String get payFullRemaining => 'Вся сумма остатка';

  @override
  String get paymentMethod => 'Способ оплаты';

  @override
  String get paymentReference => 'Номер чека / транзакции';

  @override
  String get chooseCustomer => 'Выберите клиента';

  @override
  String get noItemsYet => 'Ковры и услуги ещё не добавлены.';

  @override
  String get quoteOnCreate => 'Цену рассчитает сервер при создании заказа.';

  @override
  String get quoteUnavailable => 'Не удалось рассчитать цену.';

  @override
  String get estimateHint => 'Предварительно. Итог — после замера.';

  @override
  String get fulfilment => 'Забор и доставка';

  @override
  String get addressRequired => 'Укажите адрес.';

  @override
  String get createOrder => 'Создать заказ';

  @override
  String orderCreated(String number) {
    return 'Заказ $number создан';
  }

  @override
  String get searchCustomersHint => 'Имя, телефон или почта';

  @override
  String get filterAll => 'Все';

  @override
  String get withBalance => 'С долгом';

  @override
  String get customersEmpty => 'Клиентов пока нет';

  @override
  String get customersNoMatch => 'Подходящих клиентов нет';

  @override
  String ordersCount(int count) {
    return 'заказов: $count';
  }

  @override
  String debt(String amount) {
    return 'Долг: $amount';
  }

  @override
  String get debtLabel => 'Долг';

  @override
  String get blockCustomer => 'Заблокировать клиента';

  @override
  String get block => 'Заблокировать';

  @override
  String get unblock => 'Разблокировать';

  @override
  String blockedReason(String reason) {
    return 'Причина: $reason';
  }

  @override
  String get customerBlockedDone => 'Клиент заблокирован';

  @override
  String get customerUnblocked => 'Клиент разблокирован';

  @override
  String get statistics => 'Статистика';

  @override
  String get ordersTotal => 'Заказы';

  @override
  String ordersBreakdown(int open, int done, int closed) {
    return 'Активных: $open · завершено: $done · отменено: $closed';
  }

  @override
  String get totalBilled => 'Начислено всего';

  @override
  String get totalPaid => 'Оплачено всего';

  @override
  String get averageOrder => 'Средний заказ';

  @override
  String get orderHistory => 'История заказов';

  @override
  String get paymentsEmpty => 'Оплат нет';

  @override
  String get editCustomer => 'Изменить клиента';

  @override
  String get customerNotesHint => 'Видит только предприятие.';

  @override
  String get journal => 'Журнал';

  @override
  String get dueNow => 'Ожидают оплаты';

  @override
  String get allMethods => 'Все способы';

  @override
  String get received => 'Получено';

  @override
  String paymentsCount(int count) {
    return 'оплат: $count';
  }

  @override
  String get refunds => 'Возвраты';

  @override
  String get netReceived => 'Чистое поступление';

  @override
  String get paymentNotCompleted => 'Оплата не завершена';

  @override
  String get nothingDue => 'Нет заказов, ожидающих оплаты';

  @override
  String get servicesAndPrices => 'Услуги и цены';

  @override
  String get servicesEmpty => 'Услуг пока нет';

  @override
  String get newService => 'Новая услуга';

  @override
  String get editService => 'Изменить услугу';

  @override
  String get service => 'Услуга';

  @override
  String get serviceName => 'Название услуги';

  @override
  String get serviceKind => 'Тип услуги';

  @override
  String get pricingUnit => 'Единица цены';

  @override
  String get kindUnitFixedHint => 'Тип и единица не меняются после создания.';

  @override
  String get startingPrice => 'Начальная цена';

  @override
  String get noPrice => 'Цена не задана';

  @override
  String get currentPrice => 'Текущая цена';

  @override
  String get newPrice => 'Новая цена';

  @override
  String get newPriceHint => 'Новая цена действует сразу. Существующие заказы сохраняют прежнюю цену.';

  @override
  String get priceChanged => 'Цена обновлена';

  @override
  String get priceHistory => 'История цен';

  @override
  String get serviceActivated => 'Услуга включена';

  @override
  String get serviceDeactivated => 'Услуга отключена';

  @override
  String get employees => 'Сотрудники';

  @override
  String get employee => 'Сотрудник';

  @override
  String get employeesEmpty => 'Сотрудников пока нет';

  @override
  String get newEmployee => 'Новый сотрудник';

  @override
  String get position => 'Должность';

  @override
  String get employeeSuspended => 'Вход заблокирован';

  @override
  String get employeeInactive => 'Неактивен';

  @override
  String get lastLogin => 'Последний вход';

  @override
  String get permissions => 'Права';

  @override
  String get noPermissionsGranted => 'Права не выданы.';

  @override
  String get permissionsDefaultNone => 'По умолчанию у нового сотрудника нет прав.';

  @override
  String get savePermissions => 'Сохранить права';

  @override
  String get permissionsSaved => 'Права сохранены — действуют со следующего запроса';

  @override
  String get access => 'Доступ';

  @override
  String get activateEmployee => 'Активировать';

  @override
  String get deactivateEmployee => 'Временно отключить';

  @override
  String get deactivateEmployeeHint => 'Не сможет работать с данными предприятия.';

  @override
  String get suspendEmployee => 'Заблокировать вход';

  @override
  String get suspendEmployeeHint => 'Будет сразу выведен со всех устройств.';

  @override
  String get signOutEverywhere => 'Выйти на всех устройствах';

  @override
  String get sessionsEnded => 'Сеансы завершены';

  @override
  String get resetPassword => 'Сбросить пароль';

  @override
  String get resetPasswordHint => 'Сотрудник будет выведен со всех устройств.';

  @override
  String get passwordReset => 'Пароль обновлён';

  @override
  String get removeEmployee => 'Удалить сотрудника';

  @override
  String get removeEmployeeHint => 'История сохранится, доступ будет закрыт.';

  @override
  String get employeeRemoved => 'Сотрудник удалён';

  @override
  String get factory => 'Предприятие';

  @override
  String get factoryProfile => 'Профиль предприятия';

  @override
  String get displayName => 'Название';

  @override
  String get settings => 'Настройки';

  @override
  String get acceptsOrders => 'Принимать заказы';

  @override
  String get acceptsOrdersHint => 'Если выключить, новые заказы из приложения не поступят.';

  @override
  String get acceptsPickup => 'Забор ковров';

  @override
  String get acceptsDelivery => 'Доставка';

  @override
  String get minimumOrder => 'Минимальный заказ';

  @override
  String get workingHours => 'Часы работы';

  @override
  String get serviceDistricts => 'Районы обслуживания';

  @override
  String get serviceDistrictsHint =>
      'Отметьте районы, откуда вы можете забирать ковры. Клиенты увидят вас только в этих районах.';

  @override
  String get serviceDistrictsNone => 'Не выбраны: клиенты не найдут вас по району';

  @override
  String serviceDistrictsCount(int count) {
    return 'Выбрано: $count';
  }

  @override
  String get districtOpen => 'Открыт для клиентов';

  @override
  String get districtNotOpen => 'Ещё не открыт, можно выбрать заранее';

  @override
  String get selectAllDistricts => 'Выбрать все';

  @override
  String get clearDistricts => 'Снять выбор';

  @override
  String get readOnlyHint => 'Только просмотр: для изменений нужны права.';

  @override
  String get open => 'Открыто';

  @override
  String get closed => 'Выходной';

  @override
  String get opensAt => 'Открытие';

  @override
  String get closesAt => 'Закрытие';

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
  String get ordersCreated => 'Новых заказов';

  @override
  String get ordersCompleted => 'Завершено';

  @override
  String get ordersCancelled => 'Отменено';

  @override
  String get billedValue => 'Сумма завершённых';

  @override
  String get expenses => 'Расходы';

  @override
  String get operatingResult => 'Результат';

  @override
  String get operatingResultHint => 'Чистое поступление − расходы (не бухгалтерская прибыль)';

  @override
  String get activity => 'События';

  @override
  String get fromCustomers => 'От клиентов';

  @override
  String get allEvents => 'Все';

  @override
  String get activityEmpty => 'Событий пока нет';

  @override
  String get activityNewAppOrder => 'Новый заказ из приложения';

  @override
  String activityFinalPriced(String amount) {
    return 'Итоговая цена отправлена: $amount';
  }

  @override
  String get activityCustomerConfirmed => 'Клиент подтвердил цену';

  @override
  String get activityCustomerDeclined => 'Клиент отказался от цены';

  @override
  String get activityCustomerCancelled => 'Клиент отменил заказ';

  @override
  String get work => 'Работа';

  @override
  String get account => 'Аккаунт';

  @override
  String get language => 'Язык';

  @override
  String get changePassword => 'Изменить пароль';

  @override
  String get currentPassword => 'Текущий пароль';

  @override
  String get newPassword => 'Новый пароль';

  @override
  String get confirmPassword => 'Повторите пароль';

  @override
  String get passwordRules => '8–72 символа, буквы и цифры.';

  @override
  String get passwordsDoNotMatch => 'Пароли не совпадают.';

  @override
  String get passwordChanged => 'Пароль изменён';

  @override
  String get logout => 'Выйти';

  @override
  String get logoutConfirm => 'Выйти из аккаунта?';

  @override
  String get permFactoryView => 'Просмотр профиля предприятия';

  @override
  String get permFactoryManage => 'Изменение профиля предприятия';

  @override
  String get permEmployeesView => 'Просмотр сотрудников';

  @override
  String get permEmployeesCreate => 'Добавление сотрудников';

  @override
  String get permEmployeesUpdate => 'Управление сотрудниками';

  @override
  String get permEmployeesDelete => 'Удаление сотрудников';

  @override
  String get permCustomersView => 'Просмотр клиентов';

  @override
  String get permCustomersCreate => 'Добавление клиентов';

  @override
  String get permCustomersUpdate => 'Изменение и блокировка клиентов';

  @override
  String get permOrdersView => 'Просмотр заказов';

  @override
  String get permOrdersCreate => 'Создание заказов';

  @override
  String get permOrdersUpdate => 'Редактирование заказов';

  @override
  String get permOrdersMeasure => 'Замеры и итоговая цена';

  @override
  String get permOrdersStatusUpdate => 'Смена статуса заказа';

  @override
  String get permPaymentsView => 'Просмотр оплат';

  @override
  String get permPaymentsCreate => 'Приём оплат';

  @override
  String get permExpensesView => 'Просмотр расходов';

  @override
  String get permExpensesCreate => 'Добавление расходов';

  @override
  String get permExpensesUpdate => 'Изменение расходов';

  @override
  String get permExpensesDelete => 'Удаление расходов';

  @override
  String get permPricingView => 'Просмотр цен';

  @override
  String get permPricingManage => 'Управление ценами и скидками';

  @override
  String get permServicesView => 'Просмотр услуг';

  @override
  String get permServicesManage => 'Управление услугами';

  @override
  String get permReportsView => 'Отчёты';

  @override
  String get permAnalyticsView => 'Аналитика';

  @override
  String get permPromotionsView => 'Просмотр акций';

  @override
  String get permPromotionsManage => 'Управление акциями';

  @override
  String get permSubscriptionView => 'Просмотр подписки';

  @override
  String get permSubscriptionManage => 'Управление подпиской';

  @override
  String get permSettingsView => 'Просмотр настроек';

  @override
  String get permSettingsManage => 'Изменение настроек';

  @override
  String get permAuditLogView => 'Журнал изменений';

  @override
  String get permGroupAnalytics => 'Аналитика';

  @override
  String get permGroupAuditLog => 'Журнал';

  @override
  String get permGroupCustomers => 'Клиенты';

  @override
  String get permGroupEmployees => 'Сотрудники';

  @override
  String get permGroupExpenses => 'Расходы';

  @override
  String get permGroupFactory => 'Предприятие';

  @override
  String get permGroupOrders => 'Заказы';

  @override
  String get permGroupPayments => 'Оплаты';

  @override
  String get permGroupPricing => 'Цены';

  @override
  String get permGroupPromotions => 'Акции';

  @override
  String get permGroupReports => 'Отчёты';

  @override
  String get permGroupServices => 'Услуги';

  @override
  String get permGroupSettings => 'Настройки';

  @override
  String get permGroupSubscription => 'Подписка';

  @override
  String get periodWeek => 'Неделя';

  @override
  String get periodMonth => 'Месяц';

  @override
  String get periodQuarter => 'Квартал';

  @override
  String get periodYear => 'Год';

  @override
  String get periodCustom => 'Другой';

  @override
  String get previousPeriod => 'Предыдущий период';

  @override
  String get nextPeriod => 'Следующий период';

  @override
  String quarterLabel(String quarter, String year) {
    return '$quarter квартал $year';
  }

  @override
  String get byPaymentMethod => 'По способам оплаты';

  @override
  String collectedAndRefunded(String collected, String refunded) {
    return 'Получено: $collected · Возвращено: $refunded';
  }

  @override
  String get expensesByCategory => 'Расходы по статьям';

  @override
  String get noExpensesInPeriod => 'За этот период расходов нет';

  @override
  String entriesCount(int count) {
    return 'записей: $count';
  }

  @override
  String get pointInTime => 'на текущий момент';

  @override
  String get creditsToRefund => 'К возврату клиентам';

  @override
  String get showOrders => 'Показать заказы';

  @override
  String get categoryElectricity => 'Электроэнергия';

  @override
  String get categoryWater => 'Вода';

  @override
  String get categoryGas => 'Газ';

  @override
  String get categoryRent => 'Аренда';

  @override
  String get categorySalary => 'Зарплата';

  @override
  String get categoryDetergent => 'Моющие средства';

  @override
  String get categoryTransport => 'Транспорт';

  @override
  String get categoryEquipmentRepair => 'Ремонт оборудования';

  @override
  String get categoryAdvertising => 'Реклама';

  @override
  String get categoryOther => 'Прочее';

  @override
  String get refund => 'Возврат';

  @override
  String refundableAmount(String amount) {
    return 'Можно вернуть: $amount';
  }

  @override
  String get refundAmountHint => 'Сумма, которую вы возвращаете клиенту. Не больше переплаты.';

  @override
  String get refundMethod => 'Способ возврата';

  @override
  String get notes => 'Комментарий';

  @override
  String get refundConfirmTitle => 'Оформить возврат?';

  @override
  String refundConfirmMessage(String amount, String method) {
    return 'Клиенту будет возвращено $amount ($method). Эту запись нельзя удалить.';
  }

  @override
  String get refundRecorded => 'Возврат оформлен';

  @override
  String get errorNoCredit => 'По этому заказу нет переплаты для возврата.';

  @override
  String get errorRefundExceedsCredit => 'Сумма больше переплаты.';

  @override
  String get addExpense => 'Добавить расход';

  @override
  String get editExpense => 'Изменить расход';

  @override
  String get expense => 'Расход';

  @override
  String get allCategories => 'Все статьи';

  @override
  String get expensesTotal => 'Всего расходов';

  @override
  String get expensesEmpty => 'За этот период расходов нет';

  @override
  String get receipt => 'Чек';

  @override
  String get noReceipt => 'Чек не прикреплён';

  @override
  String get receiptUnavailable => 'Не удалось загрузить чек';

  @override
  String get addReceipt => 'Прикрепить чек';

  @override
  String get replaceReceipt => 'Заменить чек';

  @override
  String get removeReceipt => 'Удалить чек';

  @override
  String get receiptHint => 'Фото (JPG, PNG, WEBP), до 5 МБ';

  @override
  String get receiptSaved => 'Чек сохранён';

  @override
  String get receiptRemoved => 'Чек удалён';

  @override
  String get takePhoto => 'Сфотографировать';

  @override
  String get chooseFromGallery => 'Выбрать из галереи';

  @override
  String get category => 'Статья';

  @override
  String get chooseCategory => 'Выберите статью расхода';

  @override
  String get expenseDate => 'Дата';

  @override
  String get expenseRecorded => 'Расход добавлен';

  @override
  String get expenseDeleted => 'Расход удалён';

  @override
  String get deleteExpenseTitle => 'Удалить расход?';

  @override
  String get deleteExpenseMessage => 'Расход исчезнет из отчётов, но останется в истории.';

  @override
  String get recordedBy => 'Добавил(а)';

  @override
  String get editedBy => 'Изменил(а)';

  @override
  String get analytics => 'Аналитика';

  @override
  String get trend => 'Динамика';

  @override
  String get noMoneyInPeriod => 'За этот период нет поступлений и расходов';

  @override
  String get servicesAnalytics => 'Услуги';

  @override
  String get customersAnalytics => 'Клиенты';

  @override
  String get noCompletedOrders => 'За этот период нет завершённых заказов';

  @override
  String itemsCount(int count) {
    return 'позиций: $count';
  }

  @override
  String piecesCount(String quantity) {
    return '$quantity шт.';
  }

  @override
  String timesCount(String quantity) {
    return '$quantity раз';
  }

  @override
  String percent(String value) {
    return '$value %';
  }

  @override
  String get servicesTotal => 'Итого по услугам';

  @override
  String get orderAdjustments => 'Корректировки заказов';

  @override
  String get orderAdjustmentsHint => 'Доплата до минимального заказа − скидки';

  @override
  String get activeCustomers => 'Активные клиенты';

  @override
  String get activeCustomersHint => 'Оформили заказ за период';

  @override
  String get newCustomers => 'Новые клиенты';

  @override
  String get returningCustomers => 'Повторные клиенты';

  @override
  String get customersWithBalance => 'Клиенты с долгом';

  @override
  String get topCustomers => 'Крупнейшие клиенты';

  @override
  String get subscription => 'Подписка';

  @override
  String get subscriptionPlan => 'Тариф';

  @override
  String get subStateTrialing => 'Пробный период';

  @override
  String get subStateActive => 'Активна';

  @override
  String get subStatePastDue => 'Ожидается оплата';

  @override
  String get subStateExpired => 'Истекла';

  @override
  String get subStateCancelled => 'Отменена';

  @override
  String get subStateNone => 'Нет подписки';

  @override
  String trialUntil(String date) {
    return 'Пробный период до $date';
  }

  @override
  String paidUntil(String date) {
    return 'Оплачено до $date';
  }

  @override
  String endsOn(String date) {
    return 'Закончится $date';
  }

  @override
  String renewBefore(String date) {
    return 'Продлите до $date, затем приложение перейдёт в режим просмотра.';
  }

  @override
  String get readOnlyBanner => 'Подписка закончилась: данные можно смотреть, но не менять.';

  @override
  String pastDueBanner(String date) {
    return 'Ожидается оплата подписки: продлите до $date.';
  }

  @override
  String get renewalNote =>
      'Чтобы продлить подписку или сменить тариф, обратитесь к администрации платформы. Оплаты в приложении нет.';

  @override
  String get planIncludes => 'Входит в тариф';

  @override
  String get featureAnalytics => 'Аналитика';

  @override
  String get featureExports => 'Выгрузка в Excel';

  @override
  String get featureAdvancedReports => 'Расширенные отчёты (квартал, год)';

  @override
  String employeesUsage(int count, int total) {
    return 'Сотрудники: $count из $total';
  }

  @override
  String employeesUnlimited(int count) {
    return 'Сотрудники: $count (без ограничений)';
  }

  @override
  String get subscriptionPayments => 'Платежи за подписку';

  @override
  String get noSubscriptionPayments => 'Платежей пока нет';

  @override
  String pricePerMonth(String price) {
    return '$price / мес.';
  }

  @override
  String pricePerYear(String price) {
    return '$price / год';
  }

  @override
  String get featureUnavailable => 'Не входит в ваш тариф';

  @override
  String get featureUnavailableAnalytics =>
      'Аналитика недоступна на текущем тарифе. Для смены тарифа обратитесь к платформе.';

  @override
  String get featureUnavailableAdvanced => 'Квартал, год и периоды длиннее 31 дня доступны с расширенными отчётами.';

  @override
  String get featureUnavailableExports => 'Выгрузка в Excel недоступна на текущем тарифе.';

  @override
  String get errorReadOnly => 'Подписка не активна: изменения недоступны. Обратитесь к платформе.';

  @override
  String get noSubscriptionBanner => 'Нет подписки: данные можно смотреть, но не менять.';

  @override
  String errorPlanLimit(int total) {
    return 'Достигнут лимит сотрудников по тарифу ($total).';
  }

  @override
  String get shareExcel => 'Поделиться файлом Excel';

  @override
  String get activityHint => 'Здесь видны события из истории заказов.';

  @override
  String get notifications => 'Уведомления';

  @override
  String get notificationsEmpty => 'Уведомлений пока нет';

  @override
  String get notificationsHint => 'Здесь появятся новые заказы из приложения клиента и ответы клиентов.';

  @override
  String get notificationsMarkAllRead => 'Отметить все как прочитанные';

  @override
  String get unreadLabel => 'Новое';

  @override
  String get notifUnknown => 'Новое уведомление';

  @override
  String notifSubscriptionExpiring(int days, String date) {
    return 'Подписка заканчивается через $days дн. ($date)';
  }

  @override
  String get notifSubscriptionExpired => 'Подписка истекла: доступен только просмотр';

  @override
  String notifSubscriptionPaid(String amount, String date) {
    return 'Платёж за подписку зарегистрирован: $amount, до $date';
  }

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
}
