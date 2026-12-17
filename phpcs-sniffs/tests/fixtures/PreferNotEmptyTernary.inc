<?php
$a = empty( $x ) ? 'default' : $x;
echo empty( $x ) ? 'none' : 'some';
$b = array( empty( $x ) ? 1 : 2, empty( $y ) ? 3 : 4 );
$c = array( 'key' => empty( $x ) ? 5 : 6 );
$d = $y && empty( $x ) ? 'then' : 'else';
$e = $y || empty( $x ) ? 'then' : 'else';
$f = 'prefix' . empty( $x ) ? 'then' : 'else';
$g = $y ?? empty( $x ) ? 'then' : 'else';
$h = ! empty( $x ) ? 'then' : 'else';
$i = (bool) empty( $x ) ? 'then' : 'else';
$j = $y === empty( $x ) ? 'then' : 'else';
$k = $y ? empty( $x ) ? 'inner' : 'other' : 'outer';
$l = empty( $x ) ? 'then' : 'else' and $y;
$m = array( empty( $x ) ? 7 : $z['k'] );
$n = $z[ empty( $x ) ? 'a' : 'b' ];
