import 'dart:typed_data';

import 'package:dio/dio.dart';

import '../errors/api_exception.dart';
import 'api_page.dart';

/// Where the current bearer token lives while the app runs (loaded once
/// from secure storage; never logged).
class TokenHolder {
  String? token;
}

/// The only place HTTP happens. Unwraps the `{success, message, data}`
/// envelope and turns every failure into an [ApiException].
class ApiClient {
  ApiClient(
    this._dio, {
    required TokenHolder tokens,
    required void Function() onUnauthorized,
    String Function()? languageCode,
  }) {
    _dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          final token = tokens.token;
          if (token != null && options.extra['anonymous'] != true) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          options.headers['Accept'] = 'application/json';
          if (languageCode != null) options.headers['Accept-Language'] = languageCode();
          handler.next(options);
        },
        onError: (error, handler) {
          final hadToken = error.requestOptions.headers.containsKey('Authorization');
          if (error.response?.statusCode == 401 && hadToken) onUnauthorized();
          handler.next(error);
        },
      ),
    );
  }

  final Dio _dio;

  static Dio createDio(Uri baseUrl) => Dio(
    BaseOptions(
      baseUrl: '$baseUrl/',
      connectTimeout: const Duration(seconds: 15),
      receiveTimeout: const Duration(seconds: 30),
      sendTimeout: const Duration(seconds: 60),
      contentType: Headers.jsonContentType,
      responseType: ResponseType.json,
    ),
  );

  /// `data` of a successful response.
  Future<Map<String, dynamic>> get(String path, {Map<String, dynamic>? query, bool anonymous = false}) =>
      _send(() => _dio.get<dynamic>(path, queryParameters: _clean(query), options: _options(anonymous)));

  Future<ApiPage<T>> getPage<T>(
    String path,
    T Function(Map<String, dynamic>) item, {
    Map<String, dynamic>? query,
    bool anonymous = false,
  }) async {
    final body = await _body(
      () => _dio.get<dynamic>(path, queryParameters: _clean(query), options: _options(anonymous)),
    );

    return ApiPage.parse(body, item);
  }

  Future<Map<String, dynamic>> post(String path, {Object? body, bool anonymous = false}) =>
      _send(() => _dio.post<dynamic>(path, data: body, options: _options(anonymous)));

  Future<Map<String, dynamic>> patch(String path, {Object? body}) => _send(() => _dio.patch<dynamic>(path, data: body));

  Future<Map<String, dynamic>> put(String path, {Object? body}) => _send(() => _dio.put<dynamic>(path, data: body));

  Future<Map<String, dynamic>> delete(String path) => _send(() => _dio.delete<dynamic>(path));

  Future<Map<String, dynamic>> upload(
    String path, {
    required String field,
    required Uint8List bytes,
    required String filename,
    void Function(double progress)? onProgress,
  }) => _send(
    () => _dio.post<dynamic>(
      path,
      data: FormData.fromMap({field: MultipartFile.fromBytes(bytes, filename: filename)}),
      onSendProgress: onProgress == null ? null : (sent, total) => total > 0 ? onProgress(sent / total) : null,
    ),
  );

  /// A multipart form: plain [fields] plus an optional file (e.g. an
  /// expense with its receipt in one request).
  Future<Map<String, dynamic>> postForm(
    String path, {
    required Map<String, Object?> fields,
    String? fileField,
    Uint8List? bytes,
    String? filename,
  }) => _send(
    () => _dio.post<dynamic>(
      path,
      data: FormData.fromMap({
        for (final f in fields.entries)
          if (f.value != null) f.key: '${f.value}',
        if (fileField != null && bytes != null) fileField: MultipartFile.fromBytes(bytes, filename: filename),
      }),
    ),
  );

  Options _options(bool anonymous) => Options(extra: {'anonymous': anonymous});

  static Map<String, dynamic>? _clean(Map<String, dynamic>? query) =>
      query == null ? null : (Map.of(query)..removeWhere((_, v) => v == null || (v is String && v.isEmpty)));

  Future<Map<String, dynamic>> _send(Future<Response<dynamic>> Function() request) async {
    final body = await _body(request);
    final data = body['data'];

    return data is Map<String, dynamic> ? data : <String, dynamic>{};
  }

  Future<Map<String, dynamic>> _body(Future<Response<dynamic>> Function() request) async {
    try {
      final response = await request();
      final body = response.data;
      if (body is! Map<String, dynamic> || body['success'] != true) {
        throw const ApiException(ApiErrorKind.unknown);
      }

      return body;
    } on DioException catch (e) {
      throw ApiException.fromDio(e);
    }
  }
}
