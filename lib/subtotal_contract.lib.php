<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * @param SubtotalContract $layout Authorized contract annotations
 * @param Translate $langs Translations
 * @param array<int,string> $names Plain service labels
 * @param string $url Relative tab URL
 * @param bool $edit Allow editing
 * @param bool $card Return to the native card after moving a row
 */
function subtotalPrintContract($layout, $langs, array $names, string $url, bool $edit, bool $card = false)
{
	$bad = $layout->invalid($layout->blocks);
	$totals = $layout->totals();
	$start = $end = $trailing = $markers = array();
	foreach ($layout->blocks as $id => $block) {
		if (!$block['first'] && !isset($bad[$id])) {
			$markers[$block['last']][] = $id;
		} elseif ($block['depth'] < 0 && !isset($bad[$id])) {
			$trailing[$block['last']][] = $id;
		} elseif (!isset($bad[$id])) {
			$start[$block['first']][$id] = $block['depth'] ?: 10;
			if ($block['depth']) {
				$end[$block['last']][$id] = $block['depth'];
			}
		}
	}
	$positions = array_flip(array_merge(array(0), array_keys($layout->lines)));
	$revision = $layout->revision();
	$actions = static function ($id) use ($edit, $url, $langs, $layout, $positions, $revision, $card) {
		if (!$edit) {
			return '';
		}
		$html = '';
		$row = $layout->blocks[$id];
		if (!$row['first']) {
			$index = $positions[$row['last']] ?? null;
			if ($index !== null && $layout->lines) {
				$html = '<form class="inline-block" method="post" action="'.$url.'">';
				foreach (array('token' => newToken(), 'action' => 'move', 'block' => $id, 'revision' => $revision, 'card' => (int) $card) as $name => $value) {
					$html .= '<input type="hidden" name="'.$name.'" value="'.$value.'">';
				}
				if ($index > 0) {
					$html .= '<button type="submit" class="button_search" name="direction" value="-1">'.img_up().'</button>';
				}
				if ($index < count($layout->lines)) {
					$html .= '<button type="submit" class="button_search" name="direction" value="1">'.img_down().'</button>';
				}
				$html .= '</form>';
			}
			return $html.' <a class="paddingleftonly" href="'.$url.'&amp;mode=remove&amp;block='.$id.'#stedit">'.img_delete().'</a>';
		}
		foreach (array('edit' => 'Modify', 'copy' => 'Duplicate', 'remove' => 'Delete') as $mode => $key) {
			$html .= ' <a class="paddingleftonly" href="'.$url.'&amp;mode='.$mode.'&amp;block='.$id.'#stedit">'.$langs->trans($key).'</a>';
		}
		return $html;
	};
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	print '<tr class="liste_titre"><th>'.$langs->trans('Designation').'</th><th class="right">'.$langs->trans('TotalHT').'</th><th></th></tr>';
	foreach ($bad as $id => $unused) {
		print '<tr class="oddeven"><td colspan="2" class="warning">'.$langs->trans('STContractRepair').' '.dol_escape_htmltag($layout->blocks[$id]['label']).'</td><td class="right">'.$actions($id).'</td></tr>';
	}
	$printMarkers = static function ($anchor) use ($markers, $layout, $totals, $actions) {
		foreach ($markers[$anchor] ?? array() as $id) {
			$block = $layout->blocks[$id];
			$code = $block['depth'];
			$text = nl2br(dol_escape_htmltag($block['label']));
			$amount = $code > 90 ? (isset($totals[$id]) ? price($totals[$id]) : '—') : '';
			$level = $code > 90 ? 100 - $code : $code;
			print '<tr id="row-st-'.$id.'" class="'.($code > 90 ? 'liste_total' : 'oddeven').'"><td>';
			print $code === 50 ? $text : '<strong>'.str_repeat('&nbsp;', 3 * ($level - 1)).$text.'</strong>';
			print '</td><td class="right">'.$amount.'</td><td class="right">'.$actions($id).'</td></tr>';
		}
	};
	$printMarkers(0);
	if (!$names && !$layout->blocks) {
		print '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
	}
	foreach ($names as $key => $name) {
		$before = $start[$key] ?? array();
		asort($before);
		foreach ($before as $id => $level) {
			$text = nl2br(dol_escape_htmltag($layout->blocks[$id]['label']));
			print '<tr class="oddeven"><td colspan="2">'.($level === 10 ? $text : '<strong>'.str_repeat('&nbsp;', 3 * ($level - 1)).$text.'</strong>').'</td><td class="right">'.$actions($id).'</td></tr>';
		}
		$value = $layout->lines[$key]->total_ht;
		print '<tr data-st-service="'.$key.'" class="oddeven"><td>'.dol_escape_htmltag($name).'</td><td class="right">'.(is_numeric($value) ? price($value) : '—').'</td><td></td></tr>';
		$after = $end[$key] ?? array();
		arsort($after);
		foreach ($after as $id => $level) {
			print '<tr class="liste_total"><td>'.$langs->trans('STContractSubtotal').' '.dol_escape_htmltag($layout->blocks[$id]['label']).'</td><td class="right">'.(isset($totals[$id]) ? price($totals[$id]) : '—').'</td><td></td></tr>';
		}
		foreach ($trailing[$key] ?? array() as $id) {
			print '<tr class="oddeven"><td colspan="2">'.nl2br(dol_escape_htmltag($layout->blocks[$id]['label'])).'</td><td class="right">'.$actions($id).'</td></tr>';
		}
		$printMarkers($key);
	}
	print '</table></div>';
}
