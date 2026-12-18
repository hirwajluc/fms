<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Dashboard charts, rendered as plain HTML and CSS (assets/css/fms-dashboard.css).
 *
 * No chart library: values are printed, hover and keyboard focus show the details,
 * and the column charts carry a "Show as table" view. Every label is escaped here.
 *
 * Colours (validated for colour-blind readers on white): one series #257de0; status
 * approved #008a17, awaiting #f2a600, rejected #dc3c3d, draft grey; the heatmap uses
 * one blue ramp, light to dark.
 */

if(!function_exists('dash_e')){
	function dash_e($s){
		return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
	}
}

/** Numbers: hours ("12.5 h"), euro ("€1,234") or plain counts. */
function dash_fmt($kind, $v){
	$v = (float)$v;
	switch($kind){
		case 'hours':
			$r = round($v, 2);
			$s = floor($r) == $r ? number_format($r, 0) : rtrim(rtrim(number_format($r, 2), '0'), '.');
			return $s . ' h';
		case 'eur':
			return '€' . number_format($v, abs($v) >= 100 || $v == 0 ? 0 : 2);
		default:
			return number_format($v, 0);
	}
}

/** Axis ticks: in full under 10,000, compact (12K, 1.2M) on an axis that reaches it. */
function dash_axis($kind, $v, $compact){
	$prefix = $kind === 'eur' ? '€' : '';
	if($compact){
		if($v >= 1000000) return $prefix . rtrim(rtrim(number_format($v / 1000000, 1), '0'), '.') . 'M';
		if($v >= 1000)    return $prefix . rtrim(rtrim(number_format($v / 1000, 1), '0'), '.') . 'K';
	}
	return $prefix . number_format($v, floor($v) == $v ? 0 : 1);
}

function dash_bytes($b){
	$b = (float)$b;
	foreach(array('B', 'KB', 'MB', 'GB') as $i => $unit){
		if($b < 1024 || $unit === 'GB') return number_format($b, $i ? 1 : 0) . ' ' . $unit;
		$b /= 1024;
	}
}

function dash_month_label($ym, $short = FALSE){
	$t = mktime(0, 0, 0, $ym % 100, 1, intdiv($ym, 100));
	return date($short ? 'M' : 'M Y', $t);
}

function dash_empty($text){
	return '<p class="dash-empty"><i class="ti ti-chart-bar me-1" aria-hidden="true"></i>' . dash_e($text) . '</p>';
}

/** A clean axis scale above $max: ['top' => .., 'step' => ..]. */
function dash_scale($max, $integers = FALSE, $ticks = 4){
	$target = max($max * 1.1, 1e-9) / $ticks;
	$pow    = pow(10, floor(log10($target)));
	$step   = 10 * $pow;
	foreach(array(1, 2, 2.5, 5, 10) as $m){
		if($m * $pow >= $target){ $step = $m * $pow; break; }
	}
	if($integers) $step = max(1, ceil($step));
	return array('step' => $step, 'top' => $step * max(1, ceil($max * 1.1 / $step)));
}

/**
 * Horizontal bars, one row per item (name, bar, value), on one baseline.
 * $rows: [['label' => .., 'title' => full name (optional), 'value' => number]]
 */
function dash_bar_list($rows, $kind, $empty_text){
	$max = 0;
	foreach($rows as $r) $max = max($max, (float)$r['value']);
	if($max <= 0) return dash_empty($empty_text);

	$html = '<ul class="dash-bars">';
	foreach($rows as $r){
		$v     = (float)$r['value'];
		$label = $r['label'];
		$title = isset($r['title']) && $r['title'] !== '' ? $r['title'] : $label;
		$pct   = $v > 0 ? max(0.5, $v / $max * 100) : 0;
		$html .= '<li class="dash-bar-row' . ($v > 0 ? '' : ' is-zero') . '" title="' . dash_e($title . ': ' . dash_fmt($kind, $v)) . '">'
			. '<span class="dash-bar-name">' . dash_e($label)
			. ($title !== $label ? '<span class="dash-bar-sub">' . dash_e($title) . '</span>' : '') . '</span>'
			. '<span class="dash-bar-track"><span class="dash-bar-fill" style="width:' . round($pct, 2) . '%"></span></span>'
			. '<span class="dash-bar-value">' . dash_e(dash_fmt($kind, $v)) . '</span>'
			. '</li>';
	}
	return $html . '</ul>';
}

/**
 * Monthly columns, stacked by series (first series at the baseline).
 * $months: [['ym' => YYYYMM]]; $series: [['name' => .., 'color' => .., 'values' => [ym => number]]]
 */
function dash_columns($months, $series, $kind, $empty_text, $table_caption){
	$n = count($months);
	$totals = array();
	foreach($months as $m){
		$t = 0;
		foreach($series as $s) $t += (float)($s['values'][$m['ym']] ?? 0);
		$totals[$m['ym']] = $t;
	}
	$max = $totals ? max($totals) : 0;
	if($max <= 0) return dash_empty($empty_text);

	$scale   = dash_scale($max, $kind === 'count');
	$top     = $scale['top'];
	$compact = $top >= 10000;
	$every   = $n <= 12 ? 1 : ($n <= 24 ? 2 : ($n <= 48 ? 4 : 6));
	$peak    = array_search($max, $totals);
	$stacked = count($series) > 1;

	$html  = '<div class="dash-cols-wrap"><div class="dash-cols" style="--dash-n:' . $n . '">';
	$html .= '<div class="dash-cols-y" aria-hidden="true">';
	for($t = 0; $t <= $top + 1e-9; $t += $scale['step']){
		$html .= '<span style="bottom:' . round($t / $top * 100, 3) . '%">' . dash_e(dash_axis($kind, $t, $compact)) . '</span>';
	}
	$html .= '</div><div class="dash-cols-plot">';
	for($t = $scale['step']; $t <= $top + 1e-9; $t += $scale['step']){
		$html .= '<span class="dash-cols-grid" style="bottom:' . round($t / $top * 100, 3) . '%"></span>';
	}
	foreach($months as $i => $m){
		$ym    = $m['ym'];
		$total = $totals[$ym];
		$label = dash_month_label($ym);
		$parts = array();
		$tip   = '<span class="dash-tip-title">' . dash_e($label) . '</span>';
		foreach($series as $s){
			$v = (float)($s['values'][$ym] ?? 0);
			$parts[] = dash_fmt($kind, $v) . ' ' . strtolower($s['name']);
			$tip .= '<span class="dash-tip-row"><i class="dash-tip-key" style="background:' . dash_e($s['color']) . '"></i><strong>'
				. dash_e(dash_fmt($kind, $v)) . '</strong> ' . dash_e($s['name']) . '</span>';
		}
		if($stacked){
			$tip .= '<span class="dash-tip-row dash-tip-total"><strong>' . dash_e(dash_fmt($kind, $total)) . '</strong> in total</span>';
		}
		$aria = $label . ': ' . implode(', ', $parts);

		$segments = '';
		foreach(array_reverse($series) as $s){
			$v = (float)($s['values'][$ym] ?? 0);
			if($v > 0) $segments .= '<span class="dash-col-seg" style="flex-grow:' . round($v, 2) . ';background:' . dash_e($s['color']) . '"></span>';
		}
		$h = $total > 0 ? max(0.8, $total / $top * 100) : 0;
		$html .= '<div class="dash-col' . ($i >= $n / 2 ? ' dash-col-end' : '') . '" tabindex="0" aria-label="' . dash_e($aria) . '">'
			. ($h ? '<span class="dash-col-bar" style="height:' . round($h, 3) . '%">' . $segments . '</span>' : '')
			. ($ym === $peak ? '<span class="dash-col-cap" style="bottom:' . round($h, 3) . '%">' . dash_e(dash_fmt($kind, $total)) . '</span>' : '')
			. '<span class="dash-tip" role="tooltip">' . $tip . '</span>'
			. '</div>';
	}
	$html .= '</div><div class="dash-cols-x" aria-hidden="true">';
	$shown_year = NULL;
	foreach($months as $i => $m){
		$show = $i % $every === 0;
		$y    = intdiv($m['ym'], 100);
		$year = $show && $y !== $shown_year;   // the year under the first label of each year
		if($year) $shown_year = $y;
		$html .= '<span>' . ($show ? dash_e(dash_month_label($m['ym'], TRUE)) : '')
			. ($year ? '<small>' . $y . '</small>' : '') . '</span>';
	}
	$html .= '</div></div></div>';

	if($stacked){
		$html .= '<ul class="dash-legend">';
		foreach($series as $s){
			$html .= '<li><i class="dash-swatch" style="background:' . dash_e($s['color']) . '"></i>' . dash_e($s['name']) . '</li>';
		}
		$html .= '</ul>';
	}

	// The same numbers as a table
	$html .= '<details class="dash-details"><summary>Show as table</summary><div class="table-responsive">'
		. '<table class="table table-sm dash-table"><caption>' . dash_e($table_caption) . '</caption><thead><tr><th scope="col">Month</th>';
	foreach($series as $s) $html .= '<th scope="col" class="text-end">' . dash_e($s['name']) . '</th>';
	if($stacked) $html .= '<th scope="col" class="text-end">Total</th>';
	$html .= '</tr></thead><tbody>';
	foreach($months as $m){
		$html .= '<tr><th scope="row">' . dash_e(dash_month_label($m['ym'])) . '</th>';
		foreach($series as $s) $html .= '<td class="text-end">' . dash_e(dash_fmt($kind, $s['values'][$m['ym']] ?? 0)) . '</td>';
		if($stacked) $html .= '<td class="text-end">' . dash_e(dash_fmt($kind, $totals[$m['ym']])) . '</td>';
		$html .= '</tr>';
	}
	return $html . '</tbody></table></div></details>';
}

/**
 * One whole split into its parts: a thin segmented bar above a list of the parts.
 * $parts: [['label' => .., 'value' => n, 'color' => .., 'icon' => tabler icon]]
 */
function dash_segments($parts, $what, $empty_text){
	$total = 0;
	foreach($parts as $p) $total += (int)$p['value'];
	if($total <= 0) return dash_empty($empty_text);

	$aria = array();
	foreach($parts as $p) $aria[] = (int)$p['value'] . ' ' . strtolower($p['label']);
	$html = '<div class="dash-seg" role="img" aria-label="' . dash_e($what . ': ' . implode(', ', $aria)) . '">';
	foreach($parts as $p){
		if((int)$p['value'] > 0){
			$html .= '<span style="flex-grow:' . (int)$p['value'] . ';background:' . dash_e($p['color']) . '"></span>';
		}
	}
	$html .= '</div><ul class="dash-seg-list">';
	foreach($parts as $p){
		$v = (int)$p['value'];
		$html .= '<li' . ($v ? '' : ' class="is-zero"') . '><i class="dash-swatch" style="background:' . dash_e($p['color']) . '"></i>'
			. '<i class="ti ' . dash_e($p['icon']) . '" aria-hidden="true"></i>'
			. '<span class="dash-seg-name">' . dash_e($p['label']) . '</span>'
			. '<strong>' . number_format($v) . '</strong>'
			. '<span class="dash-seg-pct">' . round($v / $total * 100) . '%</span></li>';
	}
	return $html . '</ul>';
}

/**
 * Hours per row (partner or person) and month, as a table shaded by one blue ramp.
 * $rows: [['label' => .., 'title' => .., 'cells' => [ym => ['hours' => h, 'sheets' => n, 'waiting' => n]]]]
 */
function dash_heatmap($rows, $months, $row_header, $empty_text){
	$max = 0;
	foreach($rows as $r) foreach($r['cells'] as $c) $max = max($max, (float)$c['hours']);
	if(!$rows) return dash_empty($empty_text);

	// Year header (spans its months), then the months
	$years = array();
	foreach($months as $m){
		$y = intdiv($m['ym'], 100);
		$years[$y] = ($years[$y] ?? 0) + 1;
	}
	$html = '<div class="dash-heat-wrap"><table class="dash-heat"><caption class="visually-hidden">Hours per '
		. dash_e(strtolower($row_header)) . ' and month</caption><thead><tr><td class="dash-heat-corner"></td>';
	foreach($years as $y => $span){
		$html .= '<th scope="colgroup" colspan="' . $span . '" class="dash-heat-year">' . $y . '</th>';
	}
	$html .= '<td class="dash-heat-corner"></td></tr><tr><th scope="col" class="dash-heat-name">' . dash_e($row_header) . '</th>';
	foreach($months as $m){
		$html .= '<th scope="col" title="' . dash_e(dash_month_label($m['ym'])) . '">' . dash_e(dash_month_label($m['ym'], TRUE)) . '</th>';
	}
	$html .= '<th scope="col" class="dash-heat-total">Total</th></tr></thead><tbody>';

	foreach($rows as $r){
		$title = isset($r['title']) && $r['title'] !== '' ? $r['title'] : $r['label'];
		$html .= '<tr><th scope="row" class="dash-heat-name" title="' . dash_e($title) . '">' . dash_e($r['label']) . '</th>';
		$sum = 0;
		foreach($months as $m){
			$c = $r['cells'][$m['ym']] ?? NULL;
			$h = $c ? (float)$c['hours'] : 0;
			$sum += $h;
			if(!$c || $h <= 0){
				$html .= '<td class="dash-heat-none" title="' . dash_e($r['label'] . ' · ' . dash_month_label($m['ym']) . ': no timesheet') . '"></td>';
				continue;
			}
			$bin  = $max > 0 ? min(4, max(0, (int)ceil($h / $max * 5) - 1)) : 0;
			$note = $r['label'] . ' · ' . dash_month_label($m['ym']) . ': ' . dash_fmt('hours', $h) . ' in '
				. $c['sheets'] . ' timesheet' . ($c['sheets'] == 1 ? '' : 's')
				. ($c['waiting'] ? ', ' . $c['waiting'] . ' awaiting approval' : '');
			$html .= '<td class="dash-heat-b' . $bin . '" title="' . dash_e($note) . '">'
				. dash_e($h >= 1 || $h == 0 ? number_format($h, 0) : number_format($h, 1))
				. ($c['waiting'] ? '<i class="dash-heat-dot" aria-hidden="true"></i><span class="visually-hidden"> (awaiting approval)</span>' : '')
				. '</td>';
		}
		$html .= '<td class="dash-heat-total">' . dash_e(dash_fmt('hours', $sum)) . '</td></tr>';
	}
	$html .= '</tbody></table></div>';

	$html .= '<div class="dash-heat-legend"><span>Fewer hours</span>';
	for($b = 0; $b < 5; $b++) $html .= '<i class="dash-heat-b' . $b . '"></i>';
	$html .= '<span>More hours' . ($max > 0 ? ' (darkest: up to ' . dash_e(dash_fmt('hours', $max)) . ')' : '') . '</span>'
		. '<span class="ms-3"><i class="dash-heat-dot dash-heat-dot-legend" aria-hidden="true"></i>awaiting approval</span>'
		. '<span class="ms-3"><i class="dash-heat-none-key" aria-hidden="true"></i>no timesheet</span></div>';
	return $html;
}
