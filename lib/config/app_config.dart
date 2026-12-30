class AppConfig {
  AppConfig._();

  static const apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://peer-tutoring.ethiodeploy.app',
  );

  static const captchaSiteKey = String.fromEnvironment(
    'TURNSTILE_SITE_KEY',
    defaultValue: '0x4AAAAAAHH36WDQuM2C6fWC',
  );

  static const captchaBaseUrl = String.fromEnvironment(
    'TURNSTILE_BASE_URL',
    defaultValue: 'https://peer-tutoring.ethiodeploy.app/',
  );
}
