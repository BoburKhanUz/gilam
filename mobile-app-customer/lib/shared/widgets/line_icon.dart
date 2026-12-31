import 'package:flutter/material.dart';

/// The design's own thin line icons. Each is named by the Material icon it
/// stands for: one the design does not draw keeps its Material picture.
class LineIcon extends Icon {
  const LineIcon(super.icon, {super.key, super.size, super.color, super.semanticLabel, this.stroke});

  /// Line width on the 24-unit grid; by default the design's for this icon.
  final double? stroke;

  @override
  Widget build(BuildContext context) {
    final drawing = _drawings[icon];
    if (drawing == null) return super.build(context);
    final theme = IconTheme.of(context);
    final color = this.color ?? theme.color ?? const Color(0xFF000000);
    final opacity = theme.opacity ?? 1;
    // Keeps its size where the parent forces a bigger box (a field's icon, a button of a fixed size).
    final picture = Align(
      widthFactor: 1,
      heightFactor: 1,
      child: SizedBox.square(
        dimension: size ?? theme.size ?? 24,
        child: CustomPaint(
          painter: _LinePainter(
            drawing,
            opacity == 1 ? color : color.withValues(alpha: color.a * opacity),
            stroke ?? drawing.stroke,
          ),
        ),
      ),
    );

    return semanticLabel == null
        ? ExcludeSemantics(child: picture)
        : Semantics(
            label: semanticLabel,
            child: ExcludeSemantics(child: picture),
          );
  }
}

class _Drawing {
  const _Drawing(this.path, [this.stroke = 1.8]) : cutFromDisc = false;

  /// The lines are cut out of a filled circle.
  const _Drawing.disc(this.path, this.stroke) : cutFromDisc = true;

  final String path;
  final double stroke;
  final bool cutFromDisc;
}

const _home = _Drawing('M4 11 12 4l8 7v8a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z');
const _company = _Drawing('M4 9 5.5 4h13L20 9M4 9v10h16V9M4 9h16M9 19v-5h6v5');
const _receipt = _Drawing('M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6');
const _person = _Drawing('M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 20a8 8 0 0 1 16 0');
const _bell = _Drawing('M6 16v-5a6 6 0 1 1 12 0v5l2 2H4zM10 20a2 2 0 0 0 4 0');
const _pin = _Drawing('M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z');
const _truck = _Drawing(
  'M3 6h11v10H3zM14 10h4l3 3v3h-7zM7 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM17 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4z',
);
const _info = _Drawing('M12 20.5a8.5 8.5 0 1 0 0-17 8.5 8.5 0 0 0 0 17zM12 11v5M12 8v.1');
const _clock = _Drawing('M12 20.5a8.5 8.5 0 1 0 0-17 8.5 8.5 0 0 0 0 17zM12 7.5V12l3 2', 2);
const _money = _Drawing('M3 7h18v11H3zM12 15a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z');
const _plane = _Drawing('M21 4 3 11l6 2.5L11.5 20 21 4zM9 13.5 21 4', 2);
const _offline = _Drawing('M3 9a14 14 0 0 1 18 0M6 13a9 9 0 0 1 12 0M9.5 16.5a4 4 0 0 1 5 0M4 3l16 18', 2);

final _drawings = <IconData, _Drawing>{
  Icons.check_circle_rounded: const _Drawing.disc('m8 12.3 2.9 2.9 5.3-6', 2.4),
  Icons.arrow_back_rounded: const _Drawing('M19 12H5m6-6-6 6 6 6', 2),
  Icons.my_location_rounded: const _Drawing(
    'M12 18.5a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13zM12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4z'
    'M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3',
    2,
  ),
  Icons.home_outlined: _home,
  Icons.home_rounded: _home,
  Icons.edit_outlined: const _Drawing('M4 20h4L19 9l-4-4L4 16zM13 7l4 4'),
  Icons.delete_outline_rounded: const _Drawing('M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13'),
  Icons.storefront_outlined: _company,
  Icons.storefront_rounded: _company,
  Icons.warehouse_outlined: _company,
  Icons.add_rounded: const _Drawing('M12 5v14M5 12h14', 2),
  Icons.search_rounded: const _Drawing('M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM16 16l5 5', 2),
  Icons.view_list_rounded: const _Drawing('M8 6h12M8 12h12M8 18h12M4 6h.1M4 12h.1M4 18h.1', 2),
  Icons.map_outlined: const _Drawing('M9 4 3 6v14l6-2 6 2 6-2V4l-6 2zM9 4v14M15 6v14'),
  Icons.schedule_rounded: _clock,
  Icons.schedule_outlined: _clock,
  Icons.hourglass_top_rounded: _clock,
  Icons.lock_clock_outlined: _clock,
  Icons.place_outlined: _pin,
  Icons.location_on_outlined: _pin,
  Icons.check_rounded: const _Drawing('m5 12 5 5 9-10', 2),
  Icons.inventory_2_outlined: const _Drawing('m5 12 5 5 9-10'),
  Icons.thumb_up_alt_outlined: const _Drawing('m5 12 5 5 9-10'),
  Icons.check_circle_outline_rounded: const _Drawing('m2 13 4 4 8-9M11 16l1 1 9-9'),
  Icons.done_all_rounded: const _Drawing('m2 13 4 4 8-9M11 16l1 1 9-9', 2),
  Icons.call_outlined: const _Drawing(
    'M6 3h3l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v3a2 2 0 0 1-2 2A16 16 0 0 1 4 5a2 2 0 0 1 2-2z',
  ),
  Icons.telegram: _plane,
  Icons.send_outlined: _plane,
  Icons.notifications_outlined: _bell,
  Icons.notifications_none_rounded: _bell,
  Icons.chevron_right_rounded: const _Drawing('m9 6 6 6-6 6', 2),
  Icons.payments_outlined: _money,
  Icons.price_check_rounded: _money,
  Icons.air_rounded: const _Drawing('M3 9h11a2.5 2.5 0 1 0-2.5-2.5M3 13h15a2.5 2.5 0 1 1-2.5 2.5M3 17h7'),
  Icons.local_laundry_service_outlined: const _Drawing('M12 3s6 7 6 11a6 6 0 0 1-12 0c0-4 6-11 6-11z'),
  Icons.person_outline_rounded: _person,
  Icons.person_rounded: _person,
  Icons.lock_outline_rounded: const _Drawing('M6 11h12v9H6zM8.5 11V8a3.5 3.5 0 0 1 7 0v3'),
  Icons.info_outline_rounded: _info,
  Icons.error_outline_rounded: _info,
  Icons.photo_camera_outlined: const _Drawing('M4 8h4l1.5-3h5L16 8h4v11H4zM12 16.5a3 3 0 1 0 0-6 3 3 0 0 0 0 6z', 2),
  Icons.language_rounded: const _Drawing(
    'M12 20.5a8.5 8.5 0 1 0 0-17 8.5 8.5 0 0 0 0 17zM3.5 12h17M12 3.5c5 5 5 12 0 17M12 3.5c-5 5-5 12 0 17',
  ),
  Icons.logout_rounded: const _Drawing('M10 4H5v16h5M14 8l4 4-4 4M18 12H9'),
  Icons.content_paste_rounded: const _Drawing('M9 4h6v3H9zM9 5H5v15h14V5h-4'),
  Icons.receipt_long_outlined: _receipt,
  Icons.receipt_long_rounded: _receipt,
  Icons.wifi_off_rounded: _offline,
  Icons.cloud_off_rounded: _offline,
  Icons.close_rounded: const _Drawing('M6 6l12 12M18 6 6 18', 2),
  Icons.local_shipping_outlined: _truck,
  Icons.delivery_dining_outlined: _truck,
};

class _LinePainter extends CustomPainter {
  const _LinePainter(this.drawing, this.color, this.stroke);

  final _Drawing drawing;
  final Color color;
  final double stroke;

  static final _paths = <String, Path>{};

  @override
  void paint(Canvas canvas, Size size) {
    canvas.scale(size.width / 24, size.height / 24);
    final line = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = stroke
      ..strokeCap = StrokeCap.round
      ..strokeJoin = StrokeJoin.round
      ..color = color;
    final path = _paths[drawing.path] ??= svgPath(drawing.path);
    if (!drawing.cutFromDisc) {
      canvas.drawPath(path, line);

      return;
    }
    canvas
      ..saveLayer(const Rect.fromLTWH(0, 0, 24, 24), Paint())
      ..drawCircle(const Offset(12, 12), 10, Paint()..color = color)
      ..drawPath(path, line..blendMode = BlendMode.clear)
      ..restore();
  }

  @override
  bool shouldRepaint(_LinePainter old) => old.drawing != drawing || old.color != color || old.stroke != stroke;
}

/// An SVG `d` attribute as a [Path]: the commands the drawings above use.
Path svgPath(String data) {
  final path = Path();
  final tokens = RegExp('[a-zA-Z]|-?(?:[0-9]*[.][0-9]+|[0-9]+)').allMatches(data).map((m) => m[0]!).toList();
  var i = 0;
  var command = '';
  var x = 0.0, y = 0.0, startX = 0.0, startY = 0.0;
  double next() => double.parse(tokens[i++]);

  while (i < tokens.length) {
    if (double.tryParse(tokens[i]) == null) {
      command = tokens[i++];
    } else if (command == 'm' || command == 'M') {
      // More points after a move are lines.
      command = command == 'm' ? 'l' : 'L';
    }
    final dx = command == command.toLowerCase() ? x : 0.0;
    final dy = command == command.toLowerCase() ? y : 0.0;
    switch (command.toLowerCase()) {
      case 'm':
        x = startX = next() + dx;
        y = startY = next() + dy;
        path.moveTo(x, y);
      case 'l':
        x = next() + dx;
        y = next() + dy;
        path.lineTo(x, y);
      case 'h':
        x = next() + dx;
        path.lineTo(x, y);
      case 'v':
        y = next() + dy;
        path.lineTo(x, y);
      case 'c' || 's':
        // Only smooth curves that follow a line are drawn: their first control point is the start.
        final smooth = command.toLowerCase() == 's';
        final (x1, y1) = smooth ? (x, y) : (next() + dx, next() + dy);
        final (x2, y2) = (next() + dx, next() + dy);
        x = next() + dx;
        y = next() + dy;
        path.cubicTo(x1, y1, x2, y2, x, y);
      case 'a':
        final radius = Radius.elliptical(next(), next());
        next(); // Rotation: always 0 here.
        final (large, clockwise) = (next() == 1, next() == 1);
        x = next() + dx;
        y = next() + dy;
        path.arcToPoint(Offset(x, y), radius: radius, largeArc: large, clockwise: clockwise);
      case 'z':
        path.close();
        x = startX;
        y = startY;
      default:
        throw FormatException('Unknown path command $command', data);
    }
  }

  return path;
}
