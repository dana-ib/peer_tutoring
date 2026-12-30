import 'package:flutter/material.dart';

import '../config/app_config.dart';
import 'captcha_turnstile_stub.dart'
    if (dart.library.js_interop) 'captcha_turnstile_web.dart'
    as turnstile;

class CaptchaWebView extends StatefulWidget {
  final ValueChanged<String> onVerified;
  final VoidCallback onExpired;

  const CaptchaWebView({
    super.key,
    required this.onVerified,
    required this.onExpired,
  });

  @override
  State<CaptchaWebView> createState() => _CaptchaWebViewState();
}

class _CaptchaWebViewState extends State<CaptchaWebView> {
  String? _error;

  void _handleToken(String token) {
    if (mounted) setState(() => _error = null);
    widget.onVerified(token);
  }

  void _handleExpired() {
    if (mounted) setState(() => _error = 'Security check expired. Try again.');
    widget.onExpired();
  }

  void _handleError(String _) {
    if (mounted) {
      setState(() => _error = 'Security check failed. Please try again.');
    }
    widget.onExpired();
  }

  @override
  Widget build(BuildContext context) {
    if (AppConfig.captchaSiteKey.isEmpty) {
      return const Card(
        child: Padding(
          padding: EdgeInsets.all(12),
          child: Text(
            'Turnstile site key not configured. Set TURNSTILE_SITE_KEY.',
          ),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        turnstile.buildTurnstile(
          siteKey: AppConfig.captchaSiteKey,
          onToken: _handleToken,
          onExpired: _handleExpired,
          onError: _handleError,
        ),
        if (_error != null)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text(
              _error!,
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
          ),
      ],
    );
  }
}
