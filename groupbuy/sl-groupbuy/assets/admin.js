/* Group Buy admin: price-step rows, media picker, Group deal tab visibility. */
jQuery(function ($) {
  var $t = $('.slgb-tiers tbody');
  $(document).on('click', '.slgb-add', function () {
    var $r = $t.find('tr:last').clone();
    $r.find('input').val('');
    $t.append($r);
  });
  $(document).on('click', '.slgb-del', function () {
    if ($t.find('tr').length > 1) { $(this).closest('tr').remove(); } else { $(this).closest('tr').find('input').val(''); }
  });
  function tab() {
    var on = $('#_slgb_is_deal').is(':checked');
    $('.slgb_options').toggle(on);
    if (!on && $('.slgb_options').hasClass('active')) { $('.general_options a').trigger('click'); }
  }
  $('#_slgb_is_deal').on('change', tab); tab();
  $(document).on('click', '.slgb-pick', function (e) {
    e.preventDefault();
    var $in = $(this).siblings('.slgb-img');
    var f = wp.media({ title: 'Choose banner image', multiple: false, library: { type: 'image' } });
    f.on('select', function () { $in.val(f.state().get('selection').first().toJSON().url); });
    f.open();
  });
});
