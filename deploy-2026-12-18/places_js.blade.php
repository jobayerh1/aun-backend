{{-- CUSTOM (AUN, Dec 2026): Pathao City > Zone > Area pickers + price (CUSTOMIZATIONS AF). Used by the sale form's price popup and "Send to Pathao". --}}
<script>
if (! window.AunPathao) {
    window.AunPathao = {
        /**
         * $box holds select.aun-pt-city / .aun-pt-zone / .aun-pt-area. getLoc() = the location id.
         * preset = {city, zone, area, city_name, ...} (the customer's last place). onPlace() after each choice.
         */
        places: function ($box, getLoc, preset, onPlace) {
            var $city = $box.find('select.aun-pt-city'), $zone = $box.find('select.aun-pt-zone'), $area = $box.find('select.aun-pt-area');
            var $modal = $box.closest('.modal');
            [$city, $zone, $area].forEach(function ($s) {
                if ($.fn.select2) { $s.select2({ dropdownParent: $modal.length ? $modal : $(document.body), width: '100%' }); }
            });
            // The ERP's common.js runs select2 on every '.select2' inside a '.view_modal' when it opens (the sales
            // list's "Send to Pathao"). Our pickers' visible widgets carry that class, so it stacked a second, EMPTY
            // picker over ours (live 18 Dec: SLA000775 showed blank City/Zone/Area while ours held the place).
            // Undo only that: a select2 built on a widget instead of on a <select>.
            var unstack = function () {
                $box.find('span.select2-container').each(function () {
                    var $w = $(this);
                    if ($w.data('select2')) { try { $w.select2('destroy'); } catch (e) {} }
                });
            };
            $(document).off('shown.bs.modal.aunPtUnstack').on('shown.bs.modal.aunPtUnstack', '.modal', function () { setTimeout(unstack, 0); });
            setTimeout(unstack, 0);
            var fill = function ($s, type, parent, want, done) {
                $s.html('<option value="">Loading…</option>').prop('disabled', true).trigger('change.select2');
                $.get('{{ url('pathao/places') }}', { location_id: getLoc(), type: type, parent: parent || 0 }).done(function (r) {
                    var html = '<option value="">' + (type === 'area' ? 'Area (optional)' : 'Choose the ' + type) + '</option>';
                    if (r && r.list && r.list.error) {
                        html = '<option value="">' + $('<i>').text(r.list.error).html() + '</option>';
                    } else if (r && r.list) {
                        r.list.forEach(function (p) {
                            html += '<option value="' + p.id + '"' + (String(p.id) === String(want || '') ? ' selected' : '') + '>'
                                + $('<i>').text(p.name + (p.home === false ? ' (no home delivery)' : '')).html() + '</option>';
                        });
                    } else if (r && r.error) {
                        html = '<option value="">' + $('<i>').text(r.error).html() + '</option>';
                    }
                    $s.html(html).prop('disabled', false).trigger('change.select2');
                    if (done) { done(); }
                }).fail(function () {
                    $s.html('<option value="">Could not load. Close and try again.</option>').prop('disabled', false).trigger('change.select2');
                });
            };
            var clear = function ($s, text) { $s.html('<option value="">' + text + '</option>').prop('disabled', true).trigger('change.select2'); };
            $city.on('change', function () {
                clear($area, 'Area (optional)');
                if (! $city.val()) { clear($zone, 'Choose the city first'); onPlace(); return; }
                fill($zone, 'zone', $city.val(), null, onPlace);
            });
            $zone.on('change', function () {
                if (! $zone.val()) { clear($area, 'Area (optional)'); onPlace(); return; }
                fill($area, 'area', $zone.val(), null, onPlace);
            });
            $area.on('change', function () { onPlace(); });
            preset = preset || {};
            clear($zone, 'Choose the city first');
            clear($area, 'Area (optional)');
            fill($city, 'city', 0, preset.city, function () {
                if (preset.city && $city.val()) {
                    fill($zone, 'zone', preset.city, preset.zone, function () {
                        if (preset.zone && $zone.val()) { fill($area, 'area', preset.zone, preset.area, onPlace); } else { onPlace(); }
                    });
                } else { onPlace(); }
            });
        },
        /** The chosen place {city, zone, area, city_name, ...}; names are the option texts. */
        place: function ($box) {
            var out = {};
            ['city', 'zone', 'area'].forEach(function (k) {
                var $s = $box.find('select.aun-pt-' + k);
                out[k] = $s.val() || '';
                out[k + '_name'] = $s.val() ? $s.find('option:selected').text() : '';
            });
            return out;
        }
    };
}
</script>
