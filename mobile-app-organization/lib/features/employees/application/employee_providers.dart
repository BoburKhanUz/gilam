import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../data/employee_models.dart';
import '../data/employee_repository.dart';

final employeeRepositoryProvider = Provider((ref) => EmployeeRepository(ref.watch(apiClientProvider)));

final employeesProvider = FutureProvider.autoDispose.family<List<Employee>, String>(
  (ref, search) async =>
      (await ref.watch(employeeRepositoryProvider).list(search: search.isEmpty ? null : search)).items,
);

final employeeProvider = FutureProvider.autoDispose.family<Employee, int>(
  (ref, id) => ref.watch(employeeRepositoryProvider).show(id),
);

final permissionCatalogueProvider = FutureProvider.autoDispose<List<GrantablePermission>>(
  (ref) => ref.watch(employeeRepositoryProvider).catalogue(),
);
