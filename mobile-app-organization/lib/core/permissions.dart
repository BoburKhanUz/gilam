/// Permission keys exactly as the backend defines them (App\Enums\Permission,
/// docs/mobile/organization/PERMISSIONS.md). The app only hides what the
/// user cannot do; every endpoint enforces its permission itself.
abstract final class Perm {
  static const factoryView = 'factory.view';
  static const factoryManage = 'factory.manage';
  static const employeesView = 'employees.view';
  static const employeesCreate = 'employees.create';
  static const employeesUpdate = 'employees.update';
  static const customersView = 'customers.view';
  static const customersCreate = 'customers.create';
  static const customersUpdate = 'customers.update';
  static const ordersView = 'orders.view';
  static const ordersCreate = 'orders.create';
  static const ordersUpdate = 'orders.update';
  static const ordersMeasure = 'orders.measure';
  static const ordersStatusUpdate = 'orders.status_update';
  static const paymentsView = 'payments.view';
  static const paymentsCreate = 'payments.create';
  static const pricingView = 'pricing.view';
  static const pricingManage = 'pricing.manage';
  static const servicesView = 'services.view';
  static const servicesManage = 'services.manage';
  static const reportsView = 'reports.view';
  static const analyticsView = 'analytics.view';
  static const expensesView = 'expenses.view';
  static const expensesCreate = 'expenses.create';
  static const expensesUpdate = 'expenses.update';
  static const expensesDelete = 'expenses.delete';
  static const settingsView = 'settings.view';
  static const settingsManage = 'settings.manage';
  static const subscriptionView = 'subscription.view';
}
