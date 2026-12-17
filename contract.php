<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
$res = 0;
if (file_exists(__DIR__.'/../main.inc.php')) {
	$res = include __DIR__.'/../main.inc.php';
}
if (!$res && file_exists(__DIR__.'/../../main.inc.php')) {
	$res = include __DIR__.'/../../main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/contract.lib.php';
require_once DOL_DOCUMENT_ROOT.'/contrat/class/contrat.class.php';
require_once __DIR__.'/class/subtotalcompatibility.class.php';
require_once __DIR__.'/class/subtotalcontract.class.php';
require_once __DIR__.'/lib/subtotal_contract.lib.php';

/** @var DoliDB $db */
/** @var User $user */
/** @var Translate $langs */
$langs->loadLangs(array('contracts', 'bills', 'subtotal@subtotal'));
$id = GETPOSTINT('id');
$action = GETPOST('action', 'aZ09');
$mode = GETPOST('mode', 'aZ09');
$block = GETPOSTINT('block');
if (!isModEnabled('subtotal') || !SubtotalCompatibility::isFeatureAvailable('contracts')
	|| !$user->hasRight('contrat', 'lire') || $id <= 0) {
	accessforbidden();
}
restrictedArea($user, 'contrat', $id);
$object = new Contrat($db);
if ($object->fetch($id) <= 0 || !in_array((int) $object->entity, array_map('intval', explode(',', getEntity('contract'))), true)
	|| (!empty($user->socid) && (int) $object->socid !== (int) $user->socid)) {
	accessforbidden();
}
$edit = empty($user->socid) && $user->hasRight('contrat', 'creer') && (int) $object->status === Contrat::STATUS_DRAFT;
$layout = new SubtotalContract($db, $id, (int) $object->entity);
$url = dol_buildpath('/subtotal/contract.php', 1).'?id='.$id;
if (!$layout->load()) {
	dol_print_error($db);
	exit;
}
if (($block && !isset($layout->blocks[$block])) || (!$edit && ($mode || $block))) {
	accessforbidden();
}
$item = $layout->blocks[$block] ?? array('first' => 0, 'last' => 0, 'depth' => 1, 'label' => '');
if ($action === 'move') {
	if (!$edit || $_SERVER['REQUEST_METHOD'] !== 'POST' || !GETPOST('token', 'alpha', 2)) {
		accessforbidden();
	}
	$moved = $layout->moveRow(GETPOST('revision', 'aZ09', 2), $block, GETPOSTINT('direction', 2));
	if (!$moved) {
		setEventMessages($langs->trans('STContractError'), null, 'errors');
	}
	$back = GETPOSTINT('card', 2) ? dol_buildpath('/contrat/card.php', 1).'?id='.$id : $url;
	header('Location: '.$back.'#row-st-'.$block);
	exit;
}
if ($action === 'save' || $action === 'confirm_delete') {
	// main.inc.php performs native CSRF validation before dispatch.
	if (!$edit || $_SERVER['REQUEST_METHOD'] !== 'POST' || !GETPOST('token', 'alpha', 2)) {
		accessforbidden();
	}
	$delete = $action === 'confirm_delete';
	if (!$delete) {
		$depth = GETPOST('depth', 'alpha', 2);
		$item = array('first' => GETPOSTINT('first', 2), 'last' => GETPOSTINT('last', 2),
			'depth' => preg_match('/^(?:-1|[0-9])$/D', (string) $depth) ? (int) $depth : -2,
			'label' => trim(GETPOST('label', 'restricthtml', 2)));
		$item['label'] = trim(dol_string_nohtmltag($item['label'], 0));
		if ($item['depth'] <= 0) {
			$item['last'] = $item['first'];
		}
	}
	if ($layout->save(GETPOST('revision', 'aZ09', 2), $block, $item, $delete, GETPOSTINT('copyfrom', 2))) {
		setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
		header('Location: '.$url);
		exit;
	}
	setEventMessages($langs->trans('STContractError'), null, 'errors');
	if (!hash_equals($layout->revision(), GETPOST('revision', 'aZ09', 2))) {
		header('Location: '.$url);
		exit;
	}
	if (GETPOSTINT('copyfrom', 2)) {
		$block = GETPOSTINT('copyfrom', 2);
		$mode = 'copy';
	} elseif ($delete) {
		$mode = 'remove';
	}
}

$form = new Form($db);
llxHeader('', $langs->trans('STContractTab'));
$head = contract_prepare_head($object);
print dol_get_fiche_head($head, 'subtotalcontract', $langs->trans('Contract'), -1, 'contract');
dol_banner_tab($object, 'ref', '', 1, 'ref', 'none');
print '<div class="underbanner clearboth"></div>';
$names = $products = array();
foreach ($object->lines as $service) {
	$products[(int) $service->id] = trim((string) $service->product_ref.' '.(string) $service->product_label);
}
foreach ($layout->lines as $key => $line) {
	$label = isset($products[$key]) && $products[$key] !== '' ? $products[$key] : (string) $line->label;
	$name = trim($label.' '.dol_string_nohtmltag((string) $line->description));
	$names[$key] = (count($names) + 1).' · '.($name !== '' ? $name : $langs->trans('Service'));
}
print '<p class="opacitymedium">'.$langs->trans('STContractHelp').'</p>';
subtotalPrintContract($layout, $langs, $names, $url, $edit);
if ($edit && ($names || $mode === 'remove')) {
	$remove = $mode === 'remove';
	$title = $remove ? 'Delete' : ($mode === 'copy' ? 'Duplicate' : ($block ? 'Modify' : 'STContractAdd'));
	print '<div id="stedit">'.load_fiche_titre($langs->trans($title)).'</div>';
	print '<form method="post" action="'.$url.'"><input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="revision" value="'.$layout->revision().'">';
	print '<input type="hidden" name="block" value="'.($mode === 'copy' ? 0 : $block).'">';
	print '<input type="hidden" name="copyfrom" value="'.($mode === 'copy' ? $block : 0).'">';
	print '<input type="hidden" name="action" value="'.($remove ? 'confirm_delete' : 'save').'">';
	if ($remove) {
		print '<p>'.$langs->trans('STContractDelete').' <strong>'.dol_escape_htmltag($item['label']).'</strong></p>';
	} else {
		$levels = array(0 => $langs->trans('STContractText'), -1 => $langs->trans('STContractAfter'));
		for ($i = 1; $i <= 9; $i++) {
			$levels[$i] = $langs->trans('STContractLevel', $i);
		}
		print '<table class="border centpercent">';
		print '<tr><td class="titlefield fieldrequired"><label for="label">'.$langs->trans('Label').'</label></td><td><textarea class="quatrevingtpercent" required name="label" id="label" rows="2">'.dol_escape_htmltag($item['label']).'</textarea></td></tr>';
		foreach (array('depth' => 'Type', 'first' => 'STContractFirst', 'last' => 'STContractLast') as $field => $label) {
			print '<tr><td><label for="'.$field.'">'.$langs->trans($label).'</label></td><td>';
			print $form->selectarray($field, $field === 'depth' ? $levels : $names, $item[$field], 0, 0, 0, '', 0, 0, 0, '', 'minwidth200 maxwidth500');
			print '</td></tr>';
		}
		print '</table>';
	}
	print '<div class="center"><button type="submit" class="button">'.$langs->trans($remove ? 'Delete' : 'Save').'</button> <a class="button button-cancel" href="'.$url.'">'.$langs->trans('Cancel').'</a></div></form>';
}
print dol_get_fiche_end();
llxFooter();
$db->close();
