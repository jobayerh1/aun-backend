<?php
// Two PHP catalogue strings with the same English source share one index slot:
// the later one silently wins for BOTH call sites (0.51.5 found this the hard way).
$r = new ReflectionMethod( 'AUN_SP_I18N', 'groups' ); $r->setAccessible( true );
$seen = array(); $dups = array();
foreach ( $r->invoke( null ) as $gk => $g ) {
	if ( 'php' !== $g['type'] ) { continue; }
	foreach ( $g['strings'] as $slug => $d ) {
		if ( isset( $seen[ $d['en'] ] ) ) { $dups[] = $d['en'] . '  (' . $seen[ $d['en'] ] . ' / ' . $slug . ')'; }
		$seen[ $d['en'] ] = $slug;
	}
}
echo 'php strings: ' . count( $seen ) . "\n";
echo $dups ? "DUPLICATES:\n  " . implode( "\n  ", $dups ) . "\n" : "no duplicate English sources\n";
