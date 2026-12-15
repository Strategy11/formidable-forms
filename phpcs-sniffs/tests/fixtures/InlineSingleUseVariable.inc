<?php
function inline_return() {
	$count = get_count();
	return $count;
}

function inline_foreach() {
	$items = get_items();
	foreach ( $items as $item ) {
		echo $item;
	}
}

function inline_wrapped() {
	$title = get_title();
	echo strtoupper( $title );
}

function keep_after_statement() {
	$level = get_level();
	run_task();
	return $level;
}

function keep_after_block() {
	$level = get_level();
	try {
		run_task();
	} catch ( Exception $e ) {
		return 0;
	}
	return $level;
}

function keep_after_call_in_statement() {
	$level = get_level();
	return run_task() . $level;
}

function keep_conditional_use( $flag ) {
	$level = get_level();
	return $flag && $level;
}

function keep_ternary_use( $flag ) {
	$level = get_level();
	return $flag ? 1 : $level;
}

function keep_while_condition( $i ) {
	$total = get_total_items();
	while ( $i < $total ) {
		$i++;
	}
	return $i;
}
