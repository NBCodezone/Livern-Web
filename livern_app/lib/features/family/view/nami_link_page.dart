import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/states.dart';
import '../../../data/repositories/household_repository.dart';
import '../../household/bloc/household_bloc.dart';
import '../../households/bloc/households_bloc.dart';
import '../cubit/nami_link_cubit.dart';

/// Opens the "Home & sensors" page and reloads the household when a Place was linked.
void openNamiLink(BuildContext context, int householdId) {
  final householdBloc = context.read<HouseholdBloc>();
  final householdName = householdBloc.state.detail?.household.name ?? '';
  final householdsBloc = context.read<HouseholdsBloc>();
  Navigator.of(context)
      .push<bool>(
        MaterialPageRoute(
          builder: (_) => NamiLinkPage(householdId: householdId, householdName: householdName),
        ),
      )
      .then((linked) {
        if (linked == true) {
          householdBloc.add(const HouseholdLoaded());
          householdsBloc.add(HouseholdsRequested(selectId: householdId));
        }
      });
}

/// Household admins create a new Nami Place (the home's Wi-Fi sensors) in one step, or choose
/// one LIVERN registered for their account. Staff may also type any Place ID.
class NamiLinkPage extends StatelessWidget {
  const NamiLinkPage({super.key, required this.householdId, this.householdName = ''});

  final int householdId;

  /// Suggested name for a new place.
  final String householdName;

  @override
  Widget build(BuildContext context) => BlocProvider(
    create: (context) =>
        NamiLinkCubit(repository: context.read<HouseholdRepository>(), householdId: householdId)..load(),
    child: _NamiLinkView(householdName: householdName),
  );
}

class _NamiLinkView extends StatefulWidget {
  const _NamiLinkView({required this.householdName});

  final String householdName;

  @override
  State<_NamiLinkView> createState() => _NamiLinkViewState();
}

class _NamiLinkViewState extends State<_NamiLinkView> {
  final _manualPlaceId = TextEditingController();
  final _placeName = TextEditingController();
  final _zoneName = TextEditingController(text: 'Home');
  final _roomName = TextEditingController(text: 'Living room');
  String? _selected;

  @override
  void initState() {
    super.initState();
    _placeName.text = widget.householdName;
  }

  @override
  void dispose() {
    _manualPlaceId.dispose();
    _placeName.dispose();
    _zoneName.dispose();
    _roomName.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => BlocConsumer<NamiLinkCubit, NamiLinkState>(
    listener: (context, state) {
      if (state.linked) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(const SnackBar(content: Text('Sensors connected. Activity will appear in a moment.')));
        Navigator.of(context).pop(true);
      }
    },
    builder: (context, state) {
      final places = state.places;

      return Scaffold(
        appBar: AppBar(title: const Text('Home & sensors')),
        body: state.isLoading
            ? const LoadingView()
            : places == null
            ? ErrorView(
                message: state.error ?? 'Could not load your places.',
                onRetry: context.read<NamiLinkCubit>().load,
              )
            : ListView(
                padding: const EdgeInsets.all(Gap.l),
                children: [
                  if (state.error != null) ...[
                    InfoBanner(
                      text: state.error!,
                      icon: Icons.error_outline,
                      color: AppColors.danger,
                      background: AppColors.dangerSoft,
                    ),
                    const SizedBox(height: Gap.m),
                  ],
                  if (places.linkedPlaceId != null) ...[
                    InfoBanner(
                      text:
                          'This home is connected to Nami Place ${places.linkedPlaceId}. Pair new sensors from the menu: Pair devices.',
                      color: AppColors.success,
                      background: AppColors.successSoft,
                    ),
                    const SizedBox(height: Gap.m),
                  ] else
                    _CreatePlaceCard(
                      placeName: _placeName,
                      zoneName: _zoneName,
                      roomName: _roomName,
                      isBusy: state.isLinking,
                      onCreate: () => context.read<NamiLinkCubit>().create(
                        placeName: _placeName.text,
                        zoneName: _zoneName.text,
                        roomName: _roomName.text,
                      ),
                    ),
                  if (places.linkedPlaceId == null) const SectionLabel('Or use an existing place'),
                  if (places.places.isEmpty && !places.canLinkAnyPlaceId)
                    const InfoBanner(
                      text:
                          'No Nami Place is registered for your account yet. Create one above, or ask LIVERN to set it up.',
                      color: AppColors.warning,
                      background: AppColors.warningSoft,
                    ),
                  if (places.places.isNotEmpty)
                    Card(
                      child: RadioGroup<String>(
                        groupValue: _selected ?? places.linkedPlaceId,
                        onChanged: (value) => setState(() => _selected = value),
                        child: Column(
                          children: [
                            for (final place in places.places)
                              RadioListTile<String>(
                                value: place.placeId,
                                title: Text(place.label, style: const TextStyle(fontWeight: FontWeight.w600)),
                                subtitle: Text('Place ${place.placeId}'),
                              ),
                          ],
                        ),
                      ),
                    ),
                  if (places.canLinkAnyPlaceId) ...[
                    const SizedBox(height: Gap.l),
                    TextField(
                      controller: _manualPlaceId,
                      decoration: const InputDecoration(
                        labelText: 'Staff: link by Place ID',
                        prefixIcon: Icon(Icons.admin_panel_settings_outlined),
                      ),
                      onChanged: (_) => setState(() => _selected = null),
                    ),
                  ],
                  const SizedBox(height: Gap.xl),
                  FilledButton.icon(
                    onPressed: state.isLinking || _placeToLink(places.linkedPlaceId) == null
                        ? null
                        : () => context.read<NamiLinkCubit>().link(_placeToLink(places.linkedPlaceId)!),
                    icon: state.isLinking
                        ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                        : const Icon(Icons.link_rounded),
                    label: Text(state.isLinking ? 'Connecting and syncing…' : 'Connect'),
                  ),
                ],
              ),
      );
    },
  );

  String? _placeToLink(String? alreadyLinked) {
    final manual = _manualPlaceId.text.trim();
    if (manual.isNotEmpty) {
      return manual;
    }

    return _selected == alreadyLinked ? null : _selected;
  }
}

/// One-step place creation: name, first zone and first room. The household's time zone is used.
class _CreatePlaceCard extends StatelessWidget {
  const _CreatePlaceCard({
    required this.placeName,
    required this.zoneName,
    required this.roomName,
    required this.isBusy,
    required this.onCreate,
  });

  final TextEditingController placeName;
  final TextEditingController zoneName;
  final TextEditingController roomName;
  final bool isBusy;
  final VoidCallback onCreate;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(Gap.l),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Text('Create a new place', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
          const SizedBox(height: Gap.xs),
          const Text(
            'Creates your home in Nami and connects it. The Place ID is saved for you. Then pair your sensors.',
            style: TextStyle(color: AppColors.muted),
          ),
          const SizedBox(height: Gap.m),
          TextField(
            controller: placeName,
            decoration: const InputDecoration(labelText: 'Place name'),
            maxLength: 80,
          ),
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: zoneName,
                  decoration: const InputDecoration(labelText: 'First floor / zone'),
                ),
              ),
              const SizedBox(width: Gap.m),
              Expanded(
                child: TextField(
                  controller: roomName,
                  decoration: const InputDecoration(labelText: 'First room'),
                ),
              ),
            ],
          ),
          const SizedBox(height: Gap.l),
          ListenableBuilder(
            listenable: placeName,
            builder: (context, _) => FilledButton.icon(
              onPressed: isBusy || placeName.text.trim().isEmpty ? null : onCreate,
              icon: isBusy
                  ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                  : const Icon(Icons.add_home_outlined),
              label: Text(isBusy ? 'Creating and syncing…' : 'Create place'),
            ),
          ),
        ],
      ),
    ),
  );
}
