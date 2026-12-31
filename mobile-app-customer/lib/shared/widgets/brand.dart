import 'package:flutter/material.dart';

import '../../core/theme/app_theme.dart';
import 'context_ext.dart';
import 'line_icon.dart';

/// The GilamGo sign. [framed] puts a white edge around it on navy.
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, this.size = 56, this.framed = false});

  final double size;
  final bool framed;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: DecoratedBox(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(size * 0.27),
        boxShadow: framed ? const [BoxShadow(color: Colors.white, spreadRadius: 2)] : null,
      ),
      child: Image.asset('assets/brand/gilamgo.png', width: size, height: size, filterQuality: FilterQuality.medium),
    ),
  );
}

/// The sign and the name next to it.
class BrandName extends StatelessWidget {
  const BrandName({super.key, this.size = 40, this.onNavy = false});

  /// Of the sign; the name follows it.
  final double size;
  final bool onNavy;

  /// White on dark, the brand's navy on light.
  static TextStyle style(BuildContext context, {required double size, bool onNavy = false}) => Fonts.logotype(
    size: size,
    color: onNavy || context.theme.brightness == Brightness.dark ? Colors.white : context.colors.primary,
  );

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    children: [
      BrandMark(size: size, framed: onNavy),
      SizedBox(width: size / 4),
      Flexible(
        // A logotype: it grows with the text size only a little.
        child: MediaQuery.withClampedTextScaling(
          maxScaleFactor: 1.2,
          child: Text(
            context.l10n.appName,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: style(context, size: size * 0.525, onNavy: onNavy),
          ),
        ),
      ),
    ],
  );
}

Path _diamond(Offset center, double halfWidth, double halfHeight) => Path()
  ..moveTo(center.dx, center.dy - halfHeight)
  ..lineTo(center.dx + halfWidth, center.dy)
  ..lineTo(center.dx, center.dy + halfHeight)
  ..lineTo(center.dx - halfWidth, center.dy)
  ..close();

/// The carpet's diamond, one inside another, in the top right corner of a
/// navy block.
class DiamondCornerPainter extends CustomPainter {
  const DiamondCornerPainter();

  @override
  void paint(Canvas canvas, Size size) {
    final center = Offset(size.width - 20, 20);
    final line = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.6
      ..color = Colors.white.withValues(alpha: 0.16);
    canvas.clipRect(Offset.zero & size);
    for (final half in const [56.0, 38.0, 21.0]) {
      canvas.drawPath(_diamond(center, half, half), line);
    }
    canvas.drawPath(_diamond(center, 9.5, 9.5), Paint()..color = BrandColors.red);
  }

  @override
  bool shouldRepaint(DiamondCornerPainter oldDelegate) => false;
}

/// Rows of faint diamonds over the right side of a navy header.
class DiamondFieldPainter extends CustomPainter {
  const DiamondFieldPainter({this.above = 0});

  /// How much of the pattern is painted above this block by another one.
  /// Negative: counted from the bottom, whatever the block's height is.
  final double above;

  static const _cell = 44.0;

  @override
  void paint(Canvas canvas, Size size) {
    final faint = Colors.white.withValues(alpha: 0.13);
    final line = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 2
      ..color = faint;
    final fill = Paint()..color = faint;
    final origin = above < 0 ? size.height + above : -above;
    canvas.clipRect(Rect.fromLTRB(size.width - 240, 0, size.width, size.height));
    for (var x = size.width - 390 + _cell / 2; x < size.width + _cell; x += _cell) {
      for (var y = origin + _cell / 2 - _cell * 3; y < size.height + _cell; y += _cell) {
        if (y < -_cell) continue;
        canvas
          ..drawPath(_diamond(Offset(x, y), 19, 19), line)
          ..drawPath(_diamond(Offset(x, y), 7, 7), fill);
      }
    }
  }

  @override
  bool shouldRepaint(DiamondFieldPainter old) => old.above != above;
}

/// The welcome screen's carpet, scaled to the space it gets.
class CarpetPainter extends CustomPainter {
  const CarpetPainter();

  static const _width = 280.0;
  static const _height = 370.0;

  @override
  void paint(Canvas canvas, Size size) {
    if (size.isEmpty) return;
    final scale = [size.width / (_width + 40), size.height / (_height + 24), 0.9].reduce((a, b) => a < b ? a : b);
    canvas
      ..translate(size.width / 2, size.height / 2)
      ..rotate(-0.122)
      ..scale(scale)
      ..translate(-120, -170);

    Paint fill(Color color) => Paint()..color = color;
    Paint stroke(double width) => Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = width
      ..strokeCap = StrokeCap.round
      ..color = BrandColors.cream;

    for (var x = 24.0; x <= 216; x += 12) {
      canvas
        ..drawLine(Offset(x, 0), Offset(x, 12), stroke(2))
        ..drawLine(Offset(x, 328), Offset(x, 340), stroke(2));
    }
    canvas.drawRRect(RRect.fromLTRBR(12, 14, 228, 326, const Radius.circular(6)), fill(BrandColors.red));
    for (var x = 39.0; x < 210; x += 18) {
      canvas
        ..drawPath(_diamond(Offset(x, 26), 5, 4), fill(BrandColors.cream))
        ..drawPath(_diamond(Offset(x, 314), 5, 4), fill(BrandColors.cream));
    }
    for (var y = 53.0; y < 296; y += 18) {
      canvas
        ..drawPath(_diamond(Offset(24, y), 4, 5), fill(BrandColors.cream))
        ..drawPath(_diamond(Offset(216, y), 4, 5), fill(BrandColors.cream));
    }
    final field = RRect.fromLTRBR(36, 38, 204, 302, const Radius.circular(3));
    const middle = Offset(120, 170);
    canvas
      ..drawRRect(field, fill(BrandColors.navyDeep))
      ..drawRRect(field, stroke(2.5))
      ..drawPath(_diamond(middle, 56, 78), fill(BrandColors.red))
      ..drawPath(_diamond(middle, 56, 78), stroke(2.5))
      ..drawPath(_diamond(middle, 34, 48), fill(BrandColors.cream))
      ..drawPath(_diamond(middle, 16, 22), fill(BrandColors.navy));
    for (final corner in const [Offset(62, 68), Offset(178, 68), Offset(62, 272), Offset(178, 272)]) {
      canvas.drawPath(_diamond(corner, 10, 12), fill(BrandColors.cream));
    }
    for (final (center, size) in const [(Offset(244, 38), 16.0), (Offset(-6, 288), 12.0), (Offset(236, 94), 8.0)]) {
      canvas.drawPath(_sparkle(center, size), fill(Colors.white));
    }
  }

  /// A four-pointed star: "clean".
  static Path _sparkle(Offset c, double r) {
    final inner = r * 0.25;

    return Path()
      ..moveTo(c.dx, c.dy - r)
      ..lineTo(c.dx + inner, c.dy - inner)
      ..lineTo(c.dx + r, c.dy)
      ..lineTo(c.dx + inner, c.dy + inner)
      ..lineTo(c.dx, c.dy + r)
      ..lineTo(c.dx - inner, c.dy + inner)
      ..lineTo(c.dx - r, c.dy)
      ..lineTo(c.dx - inner, c.dy - inner)
      ..close();
  }

  @override
  bool shouldRepaint(CarpetPainter oldDelegate) => false;
}

/// A small carpet drawn with the sides the customer typed, so a swapped or
/// mistyped side is seen at once.
class CarpetShape extends StatelessWidget {
  const CarpetShape({super.key, required this.length, required this.width, this.size = 72, this.radius = Radii.field});

  final String length;
  final String width;
  final double size;
  final double radius;

  static double? _side(String text) {
    final value = double.tryParse(text.replaceAll(',', '.'));

    return value == null || value <= 0 ? null : value;
  }

  @override
  Widget build(BuildContext context) {
    final l = _side(length);
    final w = _side(width);
    final room = size > 50 ? size - 12 : size - 16;
    final longest = l == null || w == null ? 1.0 : (l > w ? l : w);

    return ExcludeSemantics(
      child: Container(
        width: size,
        height: size,
        alignment: Alignment.center,
        decoration: BoxDecoration(color: context.colors.primaryContainer, borderRadius: BorderRadius.circular(radius)),
        child: l == null || w == null
            ? LineIcon(Icons.straighten_rounded, size: size * 0.4, color: context.colors.onPrimaryContainer)
            : Container(
                width: (w / longest * room).clamp(size * 0.2, room),
                height: (l / longest * room).clamp(size * 0.2, room),
                decoration: BoxDecoration(
                  color: BrandColors.red,
                  borderRadius: BorderRadius.circular(size > 50 ? 3 : 2),
                  border: Border.all(color: BrandColors.navy, width: size > 50 ? 3 : 2),
                ),
                child: size > 50
                    ? Container(
                        margin: const EdgeInsets.all(1),
                        decoration: BoxDecoration(border: Border.all(color: BrandColors.cream)),
                      )
                    : null,
              ),
      ),
    );
  }
}

/// "Done" on a navy screen: a check inside the brand's diamond.
class DiamondCheck extends StatelessWidget {
  const DiamondCheck({super.key, required this.semanticLabel});

  final String semanticLabel;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: 132,
    child: CustomPaint(
      painter: const _DiamondFramePainter(),
      child: LineIcon(Icons.check_rounded, size: 52, stroke: 3, color: BrandColors.red, semanticLabel: semanticLabel),
    ),
  );
}

class _DiamondFramePainter extends CustomPainter {
  const _DiamondFramePainter();

  @override
  void paint(Canvas canvas, Size size) {
    final center = size.center(Offset.zero);
    canvas
      ..drawPath(_diamond(center, 46, 46), Paint()..color = Colors.white)
      ..drawPath(
        _diamond(center, 62, 62),
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 3
          ..color = const Color(0xFFB9C0EC),
      );
  }

  @override
  bool shouldRepaint(_DiamondFramePainter oldDelegate) => false;
}

/// The place on the map; its point is the middle of the lower edge.
class MapPin extends StatelessWidget {
  const MapPin({super.key, this.color = BrandColors.red, this.height = 54});

  final Color color;
  final double height;

  @override
  Widget build(BuildContext context) => Center(
    widthFactor: 1,
    heightFactor: 1,
    child: CustomPaint(size: Size(height * 44 / 54, height), painter: _PinPainter(color)),
  );
}

class _PinPainter extends CustomPainter {
  const _PinPainter(this.color);

  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final drop = svgPath('M22 52C10 38 3 30 3 20a19 19 0 0 1 38 0c0 10-7 18-19 32z');
    canvas
      ..scale(size.height / 54)
      ..drawPath(drop, Paint()..color = color)
      ..drawPath(
        drop,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 3
          ..color = Colors.white,
      )
      ..drawPath(svgPath('M22 12 30 20 22 28 14 20Z'), Paint()..color = Colors.white);
  }

  @override
  bool shouldRepaint(_PinPainter old) => old.color != color;
}
