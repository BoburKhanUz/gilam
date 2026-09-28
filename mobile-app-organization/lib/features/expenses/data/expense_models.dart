import 'package:carpet_mobile_core/models/json.dart';

import '../../../shared/models/enums.dart';

/// A private receipt: the URL is signed by the server and short-lived.
class ExpenseReceipt {
  const ExpenseReceipt({
    required this.url,
    required this.mimeType,
    required this.sizeBytes,
    required this.originalName,
  });

  final String url;
  final String mimeType;
  final int sizeBytes;
  final String originalName;

  bool get isImage => mimeType.startsWith('image/');

  factory ExpenseReceipt.fromJson(Map<String, dynamic> json) => ExpenseReceipt(
    url: json['url'] as String,
    mimeType: json['mime_type'] as String? ?? '',
    sizeBytes: Json.integerOrNull(json['size_bytes']) ?? 0,
    originalName: json['original_name'] as String? ?? '',
  );
}

/// `Expense` (expenses.view): whole soʻm, a business date `YYYY-MM-DD`.
class ExpenseRecord {
  const ExpenseRecord({
    required this.id,
    required this.category,
    required this.amount,
    required this.spentOn,
    this.description,
    this.hasReceipt = false,
    this.receipt,
    this.createdBy,
    this.updatedBy,
    this.createdAt,
    this.updatedAt,
  });

  final int id;
  final ExpenseCategory category;
  final int amount;
  final String spentOn;
  final String? description;
  final bool hasReceipt;

  /// Detail only.
  final ExpenseReceipt? receipt;
  final String? createdBy;
  final String? updatedBy;
  final DateTime? createdAt;
  final DateTime? updatedAt;

  static String? _name(Object? person) => Json.mapOrNull(person)?['name'] as String?;

  factory ExpenseRecord.fromJson(Map<String, dynamic> json) => ExpenseRecord(
    id: Json.integer(json['id']),
    category: ExpenseCategory.of(json['category']),
    amount: Json.integer(json['amount']),
    spentOn: json['spent_on'] as String,
    description: json['description'] as String?,
    hasReceipt: Json.boolean(json['has_receipt']),
    receipt: Json.mapOrNull(json['receipt']) == null ? null : ExpenseReceipt.fromJson(Json.map(json['receipt'])),
    createdBy: _name(json['created_by']),
    updatedBy: _name(json['updated_by']),
    createdAt: Json.dateOrNull(json['created_at']),
    updatedAt: Json.dateOrNull(json['updated_at']),
  );
}

/// What the form sends: the server sets the factory, creator and dates.
class ExpenseInput {
  const ExpenseInput({required this.category, required this.amount, required this.spentOn, this.description});

  final ExpenseCategory category;
  final int amount;
  final String spentOn;
  final String? description;

  Map<String, Object?> toJson() => {
    'category': category.wire,
    'amount': amount,
    'spent_on': spentOn,
    'description': description == null || description!.trim().isEmpty ? null : description!.trim(),
  };
}

/// A picked receipt file.
typedef ReceiptFile = ({List<int> bytes, String filename});
