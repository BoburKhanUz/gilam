import 'package:flutter/widgets.dart';
import 'package:intl/intl.dart';

import '../../../shared/widgets/context_ext.dart';

/// `2026-09-25` (the server's business date) → `25.09.2026`. Formatting only.
extension ExpenseDateFormat on BuildContext {
  String businessDate(String ymd) {
    final date = DateTime.tryParse(ymd);

    return date == null ? ymd : DateFormat('dd.MM.yyyy', languageCode).format(date);
  }
}
