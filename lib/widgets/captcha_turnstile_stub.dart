import 'package:cloudflare_turnstile/cloudflare_turnstile.dart';
import 'package:flutter/material.dart';

import '../config/app_config.dart';

Widget buildTurnstile({
  required String siteKey,
  required ValueChanged<String> onToken,
  required VoidCallback onExpired,
  required ValueChanged<String> onError,
}) {
  return SizedBox(
    width: 300,
    height: 75,
    child: CloudflareTurnstile(
      key: ValueKey(siteKey),
      siteKey: siteKey,
      baseUrl: AppConfig.captchaBaseUrl,
      onTokenReceived: onToken,
      onTokenExpired: onExpired,
      onError: (error) => onError(error.message),
    ),
  );
}
