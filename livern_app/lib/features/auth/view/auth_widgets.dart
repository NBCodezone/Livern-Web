import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';

/// "LIVERN." wordmark, as on the website.
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, this.size = 30});

  final double size;

  @override
  Widget build(BuildContext context) => Text.rich(
    TextSpan(
      text: 'LIVERN',
      style: TextStyle(fontSize: size, fontWeight: FontWeight.w800, letterSpacing: -1, color: AppColors.brandDark),
      children: const [
        TextSpan(
          text: '.',
          style: TextStyle(color: AppColors.accent),
        ),
      ],
    ),
  );
}

/// Shared frame for the signed-out screens: brand, title, a card with the form.
class AuthScaffold extends StatelessWidget {
  const AuthScaffold({
    super.key,
    required this.title,
    required this.subtitle,
    required this.child,
    this.showBack = false,
  });

  final String title;
  final String subtitle;
  final Widget child;
  final bool showBack;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: showBack ? AppBar() : null,
    body: SafeArea(
      child: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(Gap.xl),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 440),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (!showBack) ...[const Center(child: BrandMark()), const SizedBox(height: Gap.xl)],
                Text(title, style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700)),
                const SizedBox(height: Gap.xs),
                Text(subtitle, style: const TextStyle(color: AppColors.muted)),
                const SizedBox(height: Gap.xl),
                Card(
                  child: Padding(padding: const EdgeInsets.all(Gap.l), child: child),
                ),
              ],
            ),
          ),
        ),
      ),
    ),
  );
}

class FormError extends StatelessWidget {
  const FormError(this.message, {super.key});

  final String? message;

  @override
  Widget build(BuildContext context) => message == null
      ? const SizedBox.shrink()
      : Padding(
          padding: const EdgeInsets.only(bottom: Gap.m),
          child: Container(
            padding: const EdgeInsets.all(Gap.m),
            decoration: BoxDecoration(color: AppColors.dangerSoft, borderRadius: BorderRadius.circular(10)),
            child: Text(message!, style: const TextStyle(color: AppColors.danger)),
          ),
        );
}

class SubmitButton extends StatelessWidget {
  const SubmitButton({super.key, required this.label, required this.isBusy, required this.onPressed});

  final String label;
  final bool isBusy;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => FilledButton(
    onPressed: isBusy ? null : onPressed,
    child: isBusy
        ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4))
        : Text(label),
  );
}

String? requiredField(String? value, String name) =>
    (value == null || value.trim().isEmpty) ? 'Enter your $name.' : null;

String? emailField(String? value) {
  if (value == null || value.trim().isEmpty) {
    return 'Enter your email.';
  }

  return RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(value.trim()) ? null : 'Enter a valid email address.';
}
