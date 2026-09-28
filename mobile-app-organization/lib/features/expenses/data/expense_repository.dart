import 'dart:typed_data';

import 'package:carpet_mobile_core/network/api_client.dart';
import 'package:carpet_mobile_core/network/api_page.dart';

import '../../../shared/models/enums.dart';
import '../../../shared/models/report_period.dart';
import 'expense_models.dart';

/// `organization/expenses*` (Phase 10, BUSINESS_RULES §14).
class ExpenseRepository {
  ExpenseRepository(this._api);

  final ApiClient _api;

  static const pageSize = 20;

  /// [period] null = all time; `data.totals` / `data.period` are in the page's extra.
  Future<ApiPage<ExpenseRecord>> list({PeriodQuery? period, ExpenseCategory? category, int page = 1}) => _api.getPage(
    'organization/expenses',
    ExpenseRecord.fromJson,
    query: {...?period?.toQuery(), 'category': category?.wire, 'page': page, 'per_page': pageSize},
  );

  Future<ExpenseRecord> show(int id) async => _one(await _api.get('organization/expenses/$id'));

  /// One request, with the receipt when given (multipart).
  Future<ExpenseRecord> create(ExpenseInput input, {ReceiptFile? receipt}) async => _one(
    receipt == null
        ? await _api.post('organization/expenses', body: input.toJson())
        : await _api.postForm(
            'organization/expenses',
            fields: input.toJson(),
            fileField: 'receipt',
            bytes: Uint8List.fromList(receipt.bytes),
            filename: receipt.filename,
          ),
  );

  Future<ExpenseRecord> update(int id, ExpenseInput input) async =>
      _one(await _api.put('organization/expenses/$id', body: input.toJson()));

  Future<void> delete(int id) => _api.delete('organization/expenses/$id');

  Future<ExpenseRecord> uploadReceipt(int id, ReceiptFile receipt) async => _one(
    await _api.upload(
      'organization/expenses/$id/receipt',
      field: 'receipt',
      bytes: Uint8List.fromList(receipt.bytes),
      filename: receipt.filename,
    ),
  );

  Future<ExpenseRecord> removeReceipt(int id) async => _one(await _api.delete('organization/expenses/$id/receipt'));

  static ExpenseRecord _one(Map<String, dynamic> data) =>
      ExpenseRecord.fromJson(data['expense'] as Map<String, dynamic>);
}
