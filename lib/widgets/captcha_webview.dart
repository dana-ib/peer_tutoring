import 'package:cloudflare_turnstile/cloudflare_turnstile.dart';
import 'package:flutter/material.dart';

import '../config/app_config.dart';

class CaptchaWebView extends StatelessWidget {
  final ValueChanged<String> onVerified;

  const CaptchaWebView({super.key, required this.onVerified});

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

    return SizedBox(
      width: 300,
      height: 75,
      child: CloudflareTurnstile(
        key: ValueKey(AppConfig.captchaSiteKey),
        siteKey: AppConfig.captchaSiteKey,
        baseUrl: AppConfig.captchaBaseUrl,
        onTokenReceived: onVerified,
      ),
    );
  }
}
