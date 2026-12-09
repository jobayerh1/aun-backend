<?php
/**
 * The product tables on AUN App → Dust filters, Phone remote and Product mapping (1.123.0).
 *
 * Owner 2026-12-10: most projector products are discontinued, so the tables were long and
 * the current ones hard to find. The layout follows what Shopify (Active / Archived),
 * Linear and Notion (a collapsed "done" group) do:
 *   - current products first, A→Z;
 *   - discontinued products below, in ONE collapsed group ("Discontinued · 21"), opened with
 *     a click and remembered per page;
 *   - a toolbar: search by name or SKU ("/" focuses it), a "Needs attention" filter with its
 *     count, and the totals;
 *   - a search or filter that hits a discontinued row opens the group by itself;
 *   - the header row stays on screen while scrolling;
 *   - a save bar slides up once something is changed ("Unsaved changes · Discard · Save"),
 *     and leaving the page with unsaved changes asks first.
 *
 * ⚠️ Rows are only HIDDEN, never removed: their inputs are still sent on save, so a save with
 * the group closed or a search typed stores exactly what it stored before. Without JavaScript
 * every row is shown (current first, then a "Discontinued" divider).
 */

defined( 'ABSPATH' ) || exit;

class AUN_App_Product_Table {

	/** CSS/JS printed once per page. */
	private static $printed = false;

	/**
	 * Current rows first, then discontinued; A→Z inside each.
	 *
	 * @param array  $rows Rows.
	 * @param string $name Key holding the name.
	 * @param string $disc Key holding the discontinued flag.
	 * @return array
	 */
	public static function sort( array $rows, $name = 'name', $disc = 'discontinued' ) {
		usort( $rows, function ( $a, $b ) use ( $name, $disc ) {
			$da = ! empty( $a[ $disc ] ) ? 1 : 0;
			$db = ! empty( $b[ $disc ] ) ? 1 : 0;
			if ( $da !== $db ) {
				return $da - $db;
			}
			return strnatcasecmp( (string) ( $a[ $name ] ?? '' ), (string) ( $b[ $name ] ?? '' ) );
		} );
		return $rows;
	}

	/**
	 * Toolbar above a table. Opens the wrapper div; close it with close().
	 *
	 * @param string $id        Page id (remembers the open group per page).
	 * @param int    $current   Current products.
	 * @param int    $disc      Discontinued products.
	 * @param int    $attention Rows that need attention (0 = no filter shown).
	 * @param string $attn_label The filter's label ("Not set", "Needs attention").
	 * @param int    $max_width  Same as the table's, so the toolbar lines up with it (0 = full).
	 * @return string
	 */
	public static function open( $id, $current, $disc, $attention = 0, $attn_label = 'Needs attention', $max_width = 0 ) {
		$h  = self::assets();
		$h .= '<div class="aun-pt" data-pt-id="' . esc_attr( $id ) . '"' . ( $max_width > 0 ? ' style="max-width:' . (int) $max_width . 'px"' : '' ) . '>';
		$h .= '<div class="aun-pt-bar">';
		$h .= '<label class="aun-pt-search"><span class="dashicons dashicons-search" aria-hidden="true"></span>'
			. '<input type="search" placeholder="Search model or SKU" aria-label="Search model or SKU" autocomplete="off">'
			. '<kbd title="Press / to search">/</kbd></label>';
		$h .= '<div class="aun-pt-chips" role="group" aria-label="Show">'
			. '<button type="button" class="aun-pt-chip is-on" data-pt-filter="all">All</button>';
		if ( $attention > 0 ) {
			$h .= '<button type="button" class="aun-pt-chip aun-pt-chip-warn" data-pt-filter="attn">' . esc_html( $attn_label )
				. ' <span class="aun-pt-n">' . (int) $attention . '</span></button>';
		}
		$h .= '</div>';
		$h .= '<div class="aun-pt-total"><strong>' . (int) $current . '</strong> current'
			. ( $disc > 0 ? ' <span aria-hidden="true">·</span> <strong>' . (int) $disc . '</strong> discontinued' : '' ) . '</div>';
		$h .= '</div>';
		return $h;
	}

	/**
	 * The page's explanation, folded under one line so the table is the first thing seen.
	 *
	 * @param string $lead One sentence that stays visible (HTML, already escaped).
	 * @param string $body The rest (HTML, already escaped).
	 * @param string $id   Remembers open/closed per page.
	 * @return string
	 */
	public static function help( $lead, $body, $id ) {
		return self::assets()
			. ( '' !== $lead ? '<p class="aun-pt-lead">' . $lead . '</p>' : '' )
			. '<details class="aun-pt-help" data-pt-help="' . esc_attr( $id ) . '"><summary><span class="dashicons dashicons-info-outline" aria-hidden="true"></span> How this works</summary>'
			. '<div class="aun-pt-help-b">' . $body . '</div></details>';
	}

	/** Close the wrapper. */
	public static function close() {
		return '</div>';
	}

	/**
	 * Attributes for a product row.
	 *
	 * @param bool   $disc   Discontinued.
	 * @param string $key    Row key (sub-rows point at it).
	 * @param string $search Text searched (name, SKUs …).
	 * @param bool   $attn   Needs attention.
	 * @return string
	 */
	public static function row( $disc, $key, $search, $attn = false ) {
		return ' class="aun-pt-row' . ( $disc ? ' aun-pt-disc' : '' ) . '" data-pt-group="' . ( $disc ? 'disc' : 'cur' ) . '"'
			. ' data-pt-key="' . esc_attr( (string) $key ) . '"'
			. ' data-pt-text="' . esc_attr( strtolower( wp_strip_all_tags( (string) $search ) ) ) . '"'
			. ( $attn ? ' data-pt-attn="1"' : '' );
	}

	/** Attributes for a row that belongs to a product row (e.g. one SKU of it). */
	public static function child( $disc, $parent_key ) {
		return ' class="aun-pt-child' . ( $disc ? ' aun-pt-disc' : '' ) . '" data-pt-group="' . ( $disc ? 'disc' : 'cur' ) . '"'
			. ' data-pt-parent="' . esc_attr( (string) $parent_key ) . '"';
	}

	/** The collapsible "Discontinued" group row, printed before the first discontinued row. */
	public static function group_head( $count, $colspan ) {
		return '<tr class="aun-pt-head"><td colspan="' . (int) $colspan . '">'
			. '<button type="button" class="aun-pt-toggle" aria-expanded="true">'
			. '<span class="aun-pt-caret dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>'
			. '<span class="aun-pt-head-t">Discontinued</span> <span class="aun-pt-pill">' . (int) $count . '</span>'
			. '<span class="aun-pt-head-d">Kept for the customers who own them · rarely changed</span>'
			. '<span class="aun-pt-head-m"></span></button></td></tr>';
	}

	/** Amber "Not set" / warning pill. */
	public static function warn( $text ) {
		return ' <span class="aun-pt-badge aun-pt-badge-warn">' . esc_html( $text ) . '</span>';
	}

	/** Badge for a discontinued product's name cell. */
	public static function badge() {
		return ' <span class="aun-pt-badge aun-pt-badge-disc">Discontinued</span>';
	}

	/** "No product matches" row (shown by the script). */
	public static function empty_row( $colspan ) {
		return '<tr class="aun-pt-empty" hidden><td colspan="' . (int) $colspan . '">No product matches this search.</td></tr>';
	}

	/**
	 * The save bar for a form holding a product table. Put inside the form.
	 *
	 * @param string $label Save button label.
	 * @return string
	 */
	public static function save_bar( $label ) {
		return '<div class="aun-pt-save" hidden><span class="aun-pt-save-t"><span class="dashicons dashicons-edit" aria-hidden="true"></span> Unsaved changes</span>'
			. '<button type="button" class="button aun-pt-discard">Discard</button>'
			. '<button type="submit" class="button button-primary">' . esc_html( $label ) . '</button></div>';
	}

	/** CSS + JS, once. */
	private static function assets() {
		if ( self::$printed ) {
			return '';
		}
		self::$printed = true;
		$css = <<<'CSS'
.aun-pt{max-width:1240px;margin-top:12px}
.aun-pt-lead{font-size:14px;color:#3c434a;max-width:860px;margin:6px 0 8px}
.aun-pt-help{max-width:860px;margin:0 0 18px;background:#fff;border:1px solid #e2e4e7;border-radius:10px}
.aun-pt-help summary{cursor:pointer;padding:10px 14px;font-weight:600;color:#0188fe;display:flex;align-items:center;gap:6px;list-style:none}
.aun-pt-help summary::-webkit-details-marker{display:none}
.aun-pt-help[open] summary{border-bottom:1px solid #f0f0f1}
.aun-pt-help-b{padding:4px 16px 8px}
.aun-pt-help-b p{max-width:none}
.aun-pt-notes{display:flex;flex-direction:column;gap:8px;max-width:1240px;margin:0 0 6px}
.aun-pt-bar{display:flex;flex-wrap:wrap;align-items:center;gap:10px 14px;margin:0 0 10px}
.aun-pt-search{position:relative;display:flex;align-items:center;flex:0 1 320px}
.aun-pt-search .dashicons{position:absolute;left:10px;color:#8c8f94;font-size:18px;width:18px;height:18px;pointer-events:none}
.aun-pt-search input[type=search]{width:100%;height:36px;padding:0 34px 0 34px;border:1px solid #c3c4c7;border-radius:8px;font-size:14px;background:#fff;box-shadow:none}
.aun-pt-search input[type=search]:focus{border-color:#0188fe;box-shadow:0 0 0 2px rgba(1,136,254,.18);outline:0}
.aun-pt-search kbd{position:absolute;right:8px;font-size:11px;padding:1px 6px;border:1px solid #dcdcde;border-radius:4px;background:#f6f7f7;color:#646970}
.aun-pt-chips{display:flex;gap:6px}
.aun-pt-chip{height:32px;padding:0 12px;border:1px solid #dcdcde;border-radius:999px;background:#fff;color:#3c434a;font-size:13px;font-weight:500;cursor:pointer;display:inline-flex;align-items:center;gap:6px}
.aun-pt-chip:hover{border-color:#0188fe;color:#0188fe}
.aun-pt-chip.is-on{background:#0188fe;border-color:#0188fe;color:#fff}
.aun-pt-chip-warn .aun-pt-n{background:#fcf0e3;color:#9a4f00;border-radius:999px;padding:0 7px;font-size:12px;font-weight:700;line-height:18px}
.aun-pt-chip.is-on .aun-pt-n{background:rgba(255,255,255,.25);color:#fff}
.aun-pt-total{margin-left:auto;color:#646970;font-size:13px}
.aun-pt-total strong{color:#1d2327}
.aun-pt table.widefat{border:1px solid #e2e4e7;border-radius:10px;border-collapse:separate;border-spacing:0}
.aun-pt table.widefat thead th{position:sticky;top:32px;z-index:2;background:#f6f7f7;font-weight:600;color:#50575e;font-size:12px;text-transform:uppercase;letter-spacing:.4px;border-bottom:1px solid #e2e4e7}
.aun-pt table.widefat thead th:first-child{border-top-left-radius:10px}
.aun-pt table.widefat thead th:last-child{border-top-right-radius:10px}
@media screen and (max-width:782px){.aun-pt table.widefat thead th{top:46px}}
.aun-pt table.widefat td{vertical-align:middle;border-top:1px solid #f0f0f1}
.aun-pt table.widefat tbody tr:nth-child(odd){background:transparent}
.aun-pt tr.aun-pt-row:hover td,.aun-pt tr.aun-pt-child:hover td{background:#f6faff}
.aun-pt tr.aun-pt-child td{border-top:0}
.aun-pt tr.aun-pt-disc td{background:#fbfbfb;color:#50575e}
.aun-pt tr.aun-pt-disc td strong,.aun-pt tr.aun-pt-disc td a{color:#50575e}
.aun-pt-badge{display:inline-block;margin-left:6px;padding:1px 8px;border-radius:999px;background:#f0f0f1;color:#646970;font-size:11px;font-weight:600;letter-spacing:.2px;vertical-align:1px;white-space:nowrap}
.aun-pt-badge-warn{background:#fcf0e3;color:#9a4f00}
.aun-pt tr.aun-pt-disc .aun-pt-badge-disc{display:none}
.aun-pt .aun-pt-sku{font-family:Consolas,Monaco,monospace;font-size:12px;white-space:nowrap}
.aun-pt td code{white-space:nowrap;font-size:12px}
.aun-pt td:first-child{min-width:220px}
.aun-pt tr.aun-pt-head td{padding:0;background:#f6f7f7;border-top:1px solid #e2e4e7}
.aun-pt-toggle{display:flex;align-items:center;gap:8px;width:100%;padding:12px 14px;border:0;background:none;cursor:pointer;text-align:left;font-size:13px;color:#1d2327}
.aun-pt-toggle:hover{background:#eef4fb}
.aun-pt-toggle:focus-visible{outline:2px solid #0188fe;outline-offset:-2px}
.aun-pt-caret{transition:transform .15s ease;color:#646970}
.aun-pt-toggle[aria-expanded=true] .aun-pt-caret{transform:rotate(90deg)}
.aun-pt-head-t{font-weight:600}
.aun-pt-pill{background:#dcdcde;color:#3c434a;border-radius:999px;padding:0 8px;font-size:12px;font-weight:700;line-height:20px}
.aun-pt-head-d{color:#787c82;margin-left:6px}
.aun-pt-head-m{margin-left:auto;color:#0188fe;font-weight:600}
.aun-pt tr.aun-pt-empty td{text-align:center;color:#646970;padding:22px}
.aun-pt-save{position:fixed;left:50%;bottom:20px;transform:translateX(-50%);z-index:9990;display:flex;align-items:center;gap:10px;padding:10px 12px 10px 18px;background:#1d2327;color:#fff;border-radius:12px;box-shadow:0 10px 30px rgba(0,0,0,.25);animation:aunptUp .18s ease-out}
.aun-pt-save[hidden]{display:none}
.aun-pt-save-t{display:flex;align-items:center;gap:6px;margin-right:8px;font-weight:500}
.aun-pt-save .button:not(.button-primary){background:transparent;color:#fff;border-color:#646970}
@keyframes aunptUp{from{opacity:0;transform:translate(-50%,12px)}to{opacity:1;transform:translate(-50%,0)}}
@media (prefers-reduced-motion:reduce){.aun-pt-save{animation:none}.aun-pt-caret{transition:none}}
CSS;
		$js = <<<'JS'
(function(){
function ready(f){document.readyState!=='loading'?f():document.addEventListener('DOMContentLoaded',f);}
ready(function(){
  document.querySelectorAll('.aun-pt').forEach(function(w){
    var id=w.getAttribute('data-pt-id'),key='aunPt:'+id+':open';
    var q=w.querySelector('.aun-pt-search input'),filter='all';
    var head=w.querySelector('tr.aun-pt-head'),btn=head&&head.querySelector('.aun-pt-toggle');
    var meta=head&&head.querySelector('.aun-pt-head-m'),empty=w.querySelector('tr.aun-pt-empty');
    var rows=[].slice.call(w.querySelectorAll('tr.aun-pt-row'));
    var kids={};w.querySelectorAll('tr.aun-pt-child').forEach(function(c){var p=c.getAttribute('data-pt-parent');(kids[p]=kids[p]||[]).push(c);});
    var open=false;try{open=localStorage.getItem(key)==='1';}catch(e){}
    function show(r,on){r.hidden=!on;(kids[r.getAttribute('data-pt-key')]||[]).forEach(function(c){c.hidden=!on;});}
    function apply(){
      var term=(q&&q.value||'').trim().toLowerCase(),narrowed=term!==''||filter!=='all',cur=0,disc=0;
      rows.forEach(function(r){
        var hit=(!term||r.getAttribute('data-pt-text').indexOf(term)>-1)&&(filter==='all'||r.getAttribute('data-pt-attn')==='1');
        if(r.getAttribute('data-pt-group')==='disc'){if(hit)disc++;show(r,hit&&(open||narrowed));}
        else{if(hit)cur++;show(r,hit);}
      });
      if(head){
        var expanded=open||(narrowed&&disc>0);
        head.hidden=narrowed&&disc===0;
        btn.setAttribute('aria-expanded',expanded?'true':'false');
        meta.textContent=narrowed?(disc+' match'+(disc===1?'':'es')):(open?'Hide':'Show');
      }
      if(empty)empty.hidden=(cur+disc)>0;
    }
    if(btn)btn.addEventListener('click',function(){open=!(btn.getAttribute('aria-expanded')==='true');try{localStorage.setItem(key,open?'1':'0');}catch(e){}apply();});
    if(q){q.addEventListener('input',apply);q.addEventListener('keydown',function(e){if(e.key==='Escape'){q.value='';apply();}if(e.key==='Enter'){e.preventDefault();}});}
    w.querySelectorAll('[data-pt-filter]').forEach(function(c){c.addEventListener('click',function(){
      filter=c.getAttribute('data-pt-filter');w.querySelectorAll('[data-pt-filter]').forEach(function(x){x.classList.toggle('is-on',x===c);});apply();});});
    apply();
  });
  document.querySelectorAll('details[data-pt-help]').forEach(function(d){
    var k='aunPt:help:'+d.getAttribute('data-pt-help');
    try{if(localStorage.getItem(k)==='1')d.open=true;}catch(e){}
    d.addEventListener('toggle',function(){try{localStorage.setItem(k,d.open?'1':'0');}catch(e){}});
  });
  document.addEventListener('keydown',function(e){
    if(e.key!=='/'||e.ctrlKey||e.metaKey||e.altKey)return;
    var t=e.target.tagName;if(t==='INPUT'||t==='TEXTAREA'||t==='SELECT'||e.target.isContentEditable)return;
    var s=document.querySelector('.aun-pt-search input');if(s){e.preventDefault();s.focus();}
  });
  document.querySelectorAll('form').forEach(function(f){
    var bar=f.querySelector('.aun-pt-save');if(!bar)return;var dirty=false;
    function mark(e){if(e.target.closest('.aun-pt-bar'))return;if(!dirty){dirty=true;bar.hidden=false;}}
    f.addEventListener('input',mark);f.addEventListener('change',mark);
    f.addEventListener('submit',function(){dirty=false;});
    bar.querySelector('.aun-pt-discard').addEventListener('click',function(){dirty=false;f.reset();bar.hidden=true;});
    window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue='';}});
  });
});
})();
JS;
		return '<style id="aun-pt-css" data-no-optimize="1" data-no-minify="1">' . $css . '</style>'
			. '<script id="aun-pt-js" data-no-optimize="1" data-no-defer="1" data-no-minify="1" nowprocket>' . $js . '</script>';
	}
}
