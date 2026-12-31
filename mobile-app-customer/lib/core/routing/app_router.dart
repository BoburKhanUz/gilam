import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/addresses/presentation/address_form_screen.dart';
import '../../features/addresses/presentation/address_list_screen.dart';
import '../../features/auth/application/session_controller.dart';
import '../../features/auth/application/sms_sign_in.dart';
import '../../features/auth/presentation/login_screen.dart';
import '../../features/auth/presentation/name_screen.dart';
import '../../features/auth/presentation/sms_code_screen.dart';
import '../../features/auth/presentation/splash_screen.dart';
import '../../features/auth/presentation/telegram_login_screen.dart';
import '../../features/auth/presentation/welcome_screen.dart';
import '../../features/factories/presentation/factory_detail_screen.dart';
import '../../features/factories/presentation/factory_directory_screen.dart';
import '../../features/home/presentation/home_screen.dart';
import '../../features/home/presentation/main_shell.dart';
import '../../features/notifications/presentation/notifications_screen.dart';
import '../../features/orders/presentation/new_order_screen.dart';
import '../../features/orders/presentation/order_detail_screen.dart';
import '../../features/orders/presentation/order_placed_screen.dart';
import '../../features/orders/presentation/orders_screen.dart';
import '../../features/profile/presentation/change_password_screen.dart';
import '../../features/profile/presentation/edit_profile_screen.dart';
import '../../features/profile/presentation/language_screen.dart';
import '../../features/profile/presentation/privacy_screen.dart';
import '../../features/profile/presentation/profile_screen.dart';

/// Paths (CUSTOMER_MOBILE_APP.md §5); deep links map 1:1.
abstract final class Routes {
  static const splash = '/splash';
  static const welcome = '/welcome';
  static const login = '/login';
  static const telegramLogin = '/login/telegram';
  static const smsCode = '/login/code';

  /// Asked once from a new customer.
  static const yourName = '/your-name';

  /// The same text as in Profile, before signing in.
  static const privacy = '/privacy';
  static const home = '/home';
  static const factories = '/factories';
  static const orders = '/orders';
  static const notifications = '/notifications';
  static const profile = '/profile';
  static const addresses = '/profile/addresses';

  static String factory(int id) => '/factories/$id';

  /// The company directory with a search already entered (Home search).
  static String factoriesSearch(String query) => Uri(path: factories, queryParameters: {'q': query}).toString();

  static String order(int id) => '/orders/$id';
  static String newOrder(int factoryId) => '/new-order/$factoryId';
  static String orderPlaced(int orderId) => '/order-placed/$orderId';
  static const addressNew = '/address/new';
  static String addressEdit(int id) => '/address/$id';

  static const _signedOut = {welcome, login, smsCode, telegramLogin, privacy};
}

final rootNavigatorKey = GlobalKey<NavigatorState>();

/// Decides where a location may go for the current session.
@visibleForTesting
String? redirectFor(AsyncValue<Session> session, String location) {
  if (session.isLoading && !session.hasValue) return location == Routes.splash ? null : Routes.splash;
  final signedIn = session.value?.isSignedIn ?? false;
  if (!signedIn) return Routes._signedOut.contains(location) ? null : Routes.welcome;
  if (session.value!.needsName) return location == Routes.yourName ? null : Routes.yourName;
  const beforeSignIn = {Routes.splash, Routes.yourName, ...Routes._signedOut};

  return beforeSignIn.contains(location) ? Routes.home : null;
}

final routerProvider = Provider<GoRouter>((ref) {
  final refresh = ValueNotifier<int>(0);
  ref.listen(sessionProvider, (_, _) => refresh.value++);
  ref.onDispose(refresh.dispose);

  int idOf(GoRouterState state, [String name = 'id']) => int.tryParse(state.pathParameters[name] ?? '') ?? 0;

  return GoRouter(
    navigatorKey: rootNavigatorKey,
    initialLocation: Routes.splash,
    refreshListenable: refresh,
    redirect: (context, state) => redirectFor(ref.read(sessionProvider), state.matchedLocation),
    routes: [
      GoRoute(path: Routes.splash, builder: (_, _) => const SplashScreen()),
      GoRoute(path: Routes.welcome, builder: (_, _) => const WelcomeScreen()),
      GoRoute(path: Routes.login, builder: (_, _) => const LoginScreen()),
      GoRoute(path: Routes.telegramLogin, builder: (_, _) => const TelegramLoginScreen()),
      GoRoute(
        path: Routes.smsCode,
        // No code was asked for (a link, a restarted app): begin with the phone.
        redirect: (_, _) => ref.read(smsSignInProvider) == null ? Routes.login : null,
        builder: (_, _) => const SmsCodeScreen(),
      ),
      GoRoute(path: Routes.yourName, builder: (_, _) => const NameScreen()),
      GoRoute(path: Routes.privacy, builder: (_, _) => const PrivacyScreen()),
      GoRoute(
        path: '/new-order/:factoryId',
        builder: (_, s) => NewOrderScreen(factoryId: idOf(s, 'factoryId')),
      ),
      GoRoute(
        path: '/order-placed/:id',
        builder: (_, s) => OrderPlacedScreen(orderId: idOf(s)),
      ),
      GoRoute(path: Routes.addressNew, builder: (_, _) => const AddressFormScreen()),
      GoRoute(
        path: '/address/:id',
        builder: (_, s) => AddressFormScreen(addressId: idOf(s)),
      ),
      // Full screen above the tabs (Home bell, Profile): opened with push so
      // back returns where the customer was.
      GoRoute(path: Routes.notifications, builder: (_, _) => const NotificationsScreen()),
      // The tab bar belongs to the four main screens; what opens from them covers it.
      StatefulShellRoute.indexedStack(
        builder: (_, _, shell) => MainShell(shell: shell),
        branches: [
          StatefulShellBranch(
            routes: [GoRoute(path: Routes.home, builder: (_, _) => const HomeScreen())],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.factories,
                builder: (_, s) => FactoryDirectoryScreen(
                  initialQuery: s.uri.queryParameters['q'],
                  searchRequest: s.extra is DirectorySearchRequest ? s.extra! as DirectorySearchRequest : null,
                ),
                routes: [
                  GoRoute(
                    path: ':id',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, s) => FactoryDetailScreen(factoryId: idOf(s)),
                  ),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.orders,
                builder: (_, _) => const OrdersScreen(),
                routes: [
                  GoRoute(
                    path: ':id',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, s) => OrderDetailScreen(orderId: idOf(s)),
                  ),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.profile,
                builder: (_, _) => const ProfileScreen(),
                routes: [
                  GoRoute(
                    path: 'edit',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, _) => const EditProfileScreen(),
                  ),
                  GoRoute(
                    path: 'language',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, _) => const LanguageScreen(),
                  ),
                  GoRoute(
                    path: 'password',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, _) => const ChangePasswordScreen(),
                  ),
                  GoRoute(
                    path: 'privacy',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, _) => const PrivacyScreen(),
                  ),
                  GoRoute(
                    path: 'addresses',
                    parentNavigatorKey: rootNavigatorKey,
                    builder: (_, _) => const AddressListScreen(),
                  ),
                ],
              ),
            ],
          ),
        ],
      ),
    ],
  );
});
