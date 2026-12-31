import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/activity/presentation/activity_screen.dart';
import '../../features/analytics/presentation/analytics_screen.dart';
import '../../features/auth/application/session_controller.dart';
import '../../features/auth/data/auth_models.dart';
import '../../features/auth/presentation/login_screen.dart';
import '../../features/auth/presentation/splash_screen.dart';
import '../../features/catalog/presentation/service_detail_screen.dart';
import '../../features/catalog/presentation/service_form_screen.dart';
import '../../features/catalog/presentation/services_screen.dart';
import '../../features/customers/presentation/customer_detail_screen.dart';
import '../../features/customers/presentation/customer_form_screen.dart';
import '../../features/customers/presentation/customers_screen.dart';
import '../../features/employees/presentation/employee_detail_screen.dart';
import '../../features/employees/presentation/employee_form_screen.dart';
import '../../features/employees/presentation/employees_screen.dart';
import '../../features/expenses/presentation/expense_detail_screen.dart';
import '../../features/expenses/presentation/expense_form_screen.dart';
import '../../features/expenses/presentation/expenses_screen.dart';
import '../../features/factory/presentation/factory_profile_screen.dart';
import '../../features/factory/presentation/report_screen.dart';
import '../../features/factory/presentation/service_districts_screen.dart';
import '../../features/factory/presentation/settings_screen.dart';
import '../../features/factory/presentation/working_hours_screen.dart';
import '../../features/home/presentation/home_screen.dart';
import '../../features/home/presentation/main_shell.dart';
import '../../features/more/presentation/change_password_screen.dart';
import '../../features/more/presentation/language_screen.dart';
import '../../features/more/presentation/more_screen.dart';
import '../../features/orders/presentation/new_order_screen.dart';
import '../../features/orders/presentation/order_detail_screen.dart';
import '../../features/orders/presentation/orders_screen.dart';
import '../../features/notifications/presentation/notifications_screen.dart';
import '../../features/payments/presentation/payments_screen.dart';
import '../../features/subscription/presentation/subscription_screen.dart';
import '../permissions.dart';

/// Paths (docs/mobile/organization/SCREEN_MAP.md); deep links map 1:1.
abstract final class Routes {
  static const splash = '/splash';
  static const login = '/login';
  static const home = '/home';
  static const orders = '/orders';
  static const customers = '/customers';
  static const payments = '/payments';
  static const more = '/more';
  static const newOrder = '/new-order';
  static const newCustomer = '/customer-new';
  static const services = '/more/services';
  static const newService = '/service-new';
  static const employees = '/more/employees';
  static const newEmployee = '/employee-new';
  static const factory = '/more/factory';
  static const settings = '/more/settings';
  static const workingHours = '/more/hours';
  static const districts = '/more/districts';
  static const report = '/more/report';
  static const analytics = '/more/analytics';
  static const expenses = '/more/expenses';
  static const newExpense = '/expense-new';
  static const activity = '/more/activity';
  static const language = '/more/language';
  static const password = '/more/password';
  static const subscription = '/more/subscription';
  // Any member: the server decides what each one receives (Phase 13).
  static const notifications = '/notifications';

  static String order(int id) => '/orders/$id';
  static String customer(int id) => '/customers/$id';
  static String editCustomer(int id) => '/customer-edit/$id';
  static String newOrderFor(int customerId) => '$newOrder?customer=$customerId';
  static String service(int id) => '/more/services/$id';
  static String editService(int id) => '/service-edit/$id';
  static String employee(int id) => '/more/employees/$id';
  static String expense(int id) => '/more/expenses/$id';
  static String editExpense(int id) => '/expense-edit/$id';
}

/// The permission a location needs (a UI guard; the API enforces it again).
@visibleForTesting
List<String> permissionsFor(String location) => switch (location) {
  _ when location.startsWith(Routes.orders) => [Perm.ordersView],
  _ when location.startsWith(Routes.newOrder) => [Perm.ordersCreate, Perm.customersView],
  _ when location.startsWith(Routes.customers) => [Perm.customersView],
  _ when location.startsWith(Routes.newCustomer) => [Perm.customersCreate],
  _ when location.startsWith('/customer-edit') => [Perm.customersUpdate],
  _ when location.startsWith(Routes.payments) => [Perm.paymentsView],
  _ when location.startsWith(Routes.services) => [Perm.servicesView],
  _ when location.startsWith(Routes.newService) || location.startsWith('/service-edit') => [Perm.servicesManage],
  _ when location.startsWith(Routes.employees) => [Perm.employeesView],
  _ when location.startsWith(Routes.newEmployee) => [Perm.employeesCreate],
  _ when location.startsWith(Routes.factory) => [Perm.factoryView],
  _
      when location.startsWith(Routes.settings) ||
          location.startsWith(Routes.workingHours) ||
          location.startsWith(Routes.districts) =>
    [Perm.settingsView],
  _ when location.startsWith(Routes.report) => [Perm.reportsView],
  _ when location.startsWith(Routes.analytics) => [Perm.analyticsView],
  _ when location.startsWith(Routes.expenses) => [Perm.expensesView],
  _ when location.startsWith(Routes.newExpense) => [Perm.expensesCreate],
  _ when location.startsWith('/expense-edit') => [Perm.expensesUpdate, Perm.expensesView],
  _ when location.startsWith(Routes.activity) => [Perm.ordersView],
  _ when location.startsWith(Routes.subscription) => [Perm.subscriptionView],
  _ => const [],
};

/// Decides where a location may go for the current session.
@visibleForTesting
String? redirectFor(AsyncValue<Session> session, String location) {
  if (session.isLoading && !session.hasValue) return location == Routes.splash ? null : Routes.splash;
  final current = session.value;
  if (current == null || !current.isSignedIn) return location == Routes.login ? null : Routes.login;
  if (location == Routes.splash || location == Routes.login) return Routes.home;
  final OrgContext context = current.context!;

  return context.canAll(permissionsFor(location)) ? null : Routes.home;
}

final routerProvider = Provider<GoRouter>((ref) {
  final refresh = ValueNotifier<int>(0);
  ref.listen(sessionProvider, (_, _) => refresh.value++);
  ref.onDispose(refresh.dispose);

  int idOf(GoRouterState state) => int.tryParse(state.pathParameters['id'] ?? '') ?? 0;

  return GoRouter(
    initialLocation: Routes.splash,
    refreshListenable: refresh,
    redirect: (context, state) => redirectFor(ref.read(sessionProvider), state.matchedLocation),
    routes: [
      GoRoute(path: Routes.splash, builder: (_, _) => const SplashScreen()),
      GoRoute(path: Routes.login, builder: (_, _) => const LoginScreen()),
      GoRoute(
        path: Routes.newOrder,
        builder: (_, s) => NewOrderScreen(customerId: int.tryParse(s.uri.queryParameters['customer'] ?? '')),
      ),
      GoRoute(path: Routes.newCustomer, builder: (_, _) => const CustomerFormScreen()),
      GoRoute(
        path: '/customer-edit/:id',
        builder: (_, s) => CustomerFormScreen(customerId: idOf(s)),
      ),
      GoRoute(path: Routes.newService, builder: (_, _) => const ServiceFormScreen()),
      GoRoute(
        path: '/service-edit/:id',
        builder: (_, s) => ServiceFormScreen(serviceId: idOf(s)),
      ),
      GoRoute(path: Routes.newEmployee, builder: (_, _) => const EmployeeFormScreen()),
      GoRoute(path: Routes.newExpense, builder: (_, _) => const ExpenseFormScreen()),
      GoRoute(path: Routes.notifications, builder: (_, _) => const NotificationsScreen()),
      GoRoute(
        path: '/expense-edit/:id',
        builder: (_, s) => ExpenseFormScreen(expenseId: idOf(s)),
      ),
      StatefulShellRoute.indexedStack(
        builder: (_, _, shell) => MainShell(shell: shell),
        branches: [
          StatefulShellBranch(
            routes: [GoRoute(path: Routes.home, builder: (_, _) => const HomeScreen())],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.orders,
                builder: (_, _) => const OrdersScreen(),
                routes: [
                  GoRoute(
                    path: ':id',
                    builder: (_, s) => OrderDetailScreen(orderId: idOf(s)),
                  ),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.customers,
                builder: (_, _) => const CustomersScreen(),
                routes: [
                  GoRoute(
                    path: ':id',
                    builder: (_, s) => CustomerDetailScreen(customerId: idOf(s)),
                  ),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [GoRoute(path: Routes.payments, builder: (_, _) => const PaymentsScreen())],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.more,
                builder: (_, _) => const MoreScreen(),
                routes: [
                  GoRoute(
                    path: 'services',
                    builder: (_, _) => const ServicesScreen(),
                    routes: [
                      GoRoute(
                        path: ':id',
                        builder: (_, s) => ServiceDetailScreen(serviceId: idOf(s)),
                      ),
                    ],
                  ),
                  GoRoute(
                    path: 'employees',
                    builder: (_, _) => const EmployeesScreen(),
                    routes: [
                      GoRoute(
                        path: ':id',
                        builder: (_, s) => EmployeeDetailScreen(employeeId: idOf(s)),
                      ),
                    ],
                  ),
                  GoRoute(path: 'factory', builder: (_, _) => const FactoryProfileScreen()),
                  GoRoute(path: 'settings', builder: (_, _) => const SettingsScreen()),
                  GoRoute(path: 'hours', builder: (_, _) => const WorkingHoursScreen()),
                  GoRoute(path: 'districts', builder: (_, _) => const ServiceDistrictsScreen()),
                  GoRoute(path: 'report', builder: (_, _) => const ReportScreen()),
                  GoRoute(path: 'analytics', builder: (_, _) => const AnalyticsScreen()),
                  GoRoute(
                    path: 'expenses',
                    builder: (_, _) => const ExpensesScreen(),
                    routes: [
                      GoRoute(
                        path: ':id',
                        builder: (_, s) => ExpenseDetailScreen(expenseId: idOf(s)),
                      ),
                    ],
                  ),
                  GoRoute(path: 'activity', builder: (_, _) => const ActivityScreen()),
                  GoRoute(path: 'subscription', builder: (_, _) => const SubscriptionScreen()),
                  GoRoute(path: 'language', builder: (_, _) => const LanguageScreen()),
                  GoRoute(path: 'password', builder: (_, _) => const ChangePasswordScreen()),
                ],
              ),
            ],
          ),
        ],
      ),
    ],
  );
});
