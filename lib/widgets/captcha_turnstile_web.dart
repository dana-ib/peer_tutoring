import 'dart:async';
import 'dart:js_interop';
import 'dart:js_interop_unsafe';
import 'dart:ui_web' as ui;

import 'package:flutter/material.dart';
import 'package:web/web.dart' as web;

@JS('turnstile.render')
external JSString? _turnstileRender(web.HTMLElement container, JSAny options);

@JS('turnstile.remove')
external void _turnstileRemove(JSString widgetId);

Future<void>? _scriptLoad;

Future<void> _ensureTurnstileScript() {
  if (globalContext.hasProperty('turnstile'.toJS).toDart) {
    return Future<void>.value();
  }
  return _scriptLoad ??= _loadTurnstileScript();
}

Future<void> _loadTurnstileScript() {
  final completer = Completer<void>();
  final script = web.HTMLScriptElement()
    ..src =
        'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
    ..async = true
    ..defer = true;
  script.addEventListener(
    'load',
    ((web.Event _) {
      if (!completer.isCompleted) completer.complete();
    }).toJS,
  );
  script.addEventListener(
    'error',
    ((web.Event _) {
      if (!completer.isCompleted) {
        completer.completeError(StateError('Turnstile script failed to load'));
      }
      _scriptLoad = null;
    }).toJS,
  );
  web.document.head!.append(script);
  return completer.future;
}

class _TurnstileCallbacks {
  const _TurnstileCallbacks(this.onToken, this.onExpired, this.onError);

  final ValueChanged<String> onToken;
  final VoidCallback onExpired;
  final ValueChanged<String> onError;

  @JSExport('onTurnstileToken')
  void tokenReceived(JSString token) => onToken(token.toDart);

  @JSExport('onTurnstileExpired')
  void tokenExpired() => onExpired();

  @JSExport('onTurnstileError')
  void errorReceived(JSString code) => onError(code.toDart);
}

Widget buildTurnstile({
  required String siteKey,
  required ValueChanged<String> onToken,
  required VoidCallback onExpired,
  required ValueChanged<String> onError,
}) {
  return _TurnstileWebWidget(
    key: ValueKey(siteKey),
    siteKey: siteKey,
    onToken: onToken,
    onExpired: onExpired,
    onError: onError,
  );
}

class _TurnstileWebWidget extends StatefulWidget {
  const _TurnstileWebWidget({
    super.key,
    required this.siteKey,
    required this.onToken,
    required this.onExpired,
    required this.onError,
  });

  final String siteKey;
  final ValueChanged<String> onToken;
  final VoidCallback onExpired;
  final ValueChanged<String> onError;

  @override
  State<_TurnstileWebWidget> createState() => _TurnstileWebWidgetState();
}

class _TurnstileWebWidgetState extends State<_TurnstileWebWidget> {
  static int _nextViewId = 0;

  late final String _viewType = 'turnstile-widget-${_nextViewId++}';
  late final _TurnstileCallbacks _callbacks = _TurnstileCallbacks(
    widget.onToken,
    widget.onExpired,
    widget.onError,
  );
  web.HTMLDivElement? _container;
  String? _widgetId;

  @override
  void initState() {
    super.initState();
    ui.platformViewRegistry.registerViewFactory(_viewType, (int viewId) {
      final container = web.HTMLDivElement()
        ..style.width = '300px'
        ..style.height = '65px';
      _container = container;
      return container;
    });
  }

  Future<void> _render() async {
    try {
      await _ensureTurnstileScript();
      if (!mounted || _container == null) return;

      final options = JSObject()
        ..setProperty('sitekey'.toJS, widget.siteKey.toJS)
        ..setProperty('callback'.toJS, _callbacks.tokenReceived.toJS)
        ..setProperty('expired-callback'.toJS, _callbacks.tokenExpired.toJS)
        ..setProperty('error-callback'.toJS, _callbacks.errorReceived.toJS);
      final widgetId = _turnstileRender(_container!, options);
      if (widgetId == null) {
        widget.onError('Unable to render Turnstile');
        return;
      }
      _widgetId = widgetId.toDart;
    } catch (_) {
      if (mounted) widget.onError('Unable to load Turnstile');
    }
  }

  @override
  void dispose() {
    final widgetId = _widgetId;
    if (widgetId != null) _turnstileRemove(widgetId.toJS);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => SizedBox(
    width: 300,
    height: 75,
    child: HtmlElementView(
      viewType: _viewType,
      onPlatformViewCreated: (_) => _render(),
    ),
  );
}
