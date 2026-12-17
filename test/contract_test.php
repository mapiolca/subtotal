<?php
// php -d extension=pdo_sqlite test/contract_test.php
// SPDX-License-Identifier: GPL-3.0-or-later
if (PHP_SAPI !== 'cli') {
	exit(1);
}
require_once __DIR__.'/../class/subtotal.class.php';
require_once __DIR__.'/../class/subtotalcontract.class.php';
require_once __DIR__.'/../lib/subtotal_contract.lib.php';
define('MAIN_DB_PREFIX', 'erp_');

function checkContract($test, $message)
{
	if (!$test) {
		throw new RuntimeException($message);
	}
}
function price2num($value, $mode)
{
	checkContract($mode === 'MT', 'Native amount precision');
	return $value;
}
function newToken() { return 'test-token'; }
function img_up() { return 'Up'; }
function img_down() { return 'Down'; }
function img_delete() { return 'Delete'; }
function price($value) { return (string) $value; }
function dol_escape_htmltag($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function dol_string_nohtmltag($value) { return strip_tags($value); }
function getDolGlobalString($key) { return ''; }

// SQLite exercises the SQL and rollback paths, not MariaDB row locks.
class DoliDB
{
	public $pdo;
	public $failCommit = false;
	public function query($sql) { return $this->pdo->query(str_replace(' FOR UPDATE', '', $sql)); }
	public function fetch_object($res) { return $res->fetchObject(); }
	public function last_insert_id($table) { return $this->pdo->lastInsertId(); }
	public function escape($text) { return substr($this->pdo->quote($text), 1, -1); }
	public function begin() { return $this->pdo->beginTransaction(); }
	public function commit() { return !$this->failCommit && $this->pdo->commit(); }
	public function rollback() { return $this->pdo->rollBack(); }
}

$db = new DoliDB();
$db->pdo = new PDO('sqlite::memory:');
$db->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->query('CREATE TABLE erp_contrat (rowid integer, entity integer, statut integer)');
$db->query('INSERT INTO erp_contrat VALUES (1,2,0),(2,3,0)');
$db->query('CREATE TABLE erp_contratdet (rowid integer, fk_contrat integer, rang integer, description text, label text, total_ht real, fk_product integer, qty integer)');
$db->query("INSERT INTO erp_contratdet VALUES (4,1,1,'A','',500,2,1),(5,1,2,'B','',250,3,1),(6,1,3,'C','',0,4,1),(7,2,1,'D','',99,5,1)");
$db->query(str_replace(array('llx_', 'AUTO_INCREMENT', 'ENGINE=innodb'), array('erp_', '', ''), file_get_contents(__DIR__.'/../sql/llx_subtotal_contract.sql')));
$layout = new SubtotalContract($db, 1, 2);
checkContract($layout->load() && count($layout->lines) === 3, 'Contract scope');
$before = $layout->revision();
$b = array('first' => 4, 'last' => 6, 'depth' => 1, 'label' => "L'entretien <x>");
checkContract($layout->save($before, 0, $b, false), 'Insert');
checkContract(!$layout->save($before, 0, $b, false), 'Stale revision');
$layout->load();
checkContract(!$layout->save($layout->revision(), 1, array('last' => 7) + $b, false), 'Foreign anchor');
checkContract($layout->save($layout->revision(), 0, array('depth' => 2, 'last' => 5) + $b, false), 'Nested');
$layout->load();
checkContract($layout->totals() === array(2 => 750.0, 1 => 750.0), 'Nested, no double count');
checkContract(!$layout->save($layout->revision(), 0, array('depth' => 3, 'first' => 5) + $b, false), 'Crossing');
checkContract(!$layout->save($layout->revision(), 88, $b, true), 'Foreign deletion');
$db->failCommit = true;
checkContract(!$layout->save($layout->revision(), 1, $b, true), 'Commit failure');
$db->failCommit = false;
$layout->load();
checkContract(count($layout->blocks) === 2, 'Rollback');
$langs = new class {
	public function load($key) {}
	public function trans($key) { return $key; }
};
ob_start();
subtotalPrintContract($layout, $langs, array(4 => 'A', 5 => 'B', 6 => 'C'), 'contract.php?id=1', false);
$html = ob_get_clean();
checkContract(strpos($html, '&lt;x&gt;') !== false && strpos($html, 'mode=') === false, 'Escaped read-only view');
$db->query('UPDATE erp_contrat SET statut=1 WHERE rowid=1');
checkContract(!$layout->save($layout->revision(), 1, $b, true), 'Validated contract');
$db->query('UPDATE erp_contrat SET statut=0 WHERE rowid=1');
$db->query('UPDATE erp_contratdet SET total_ht=NULL WHERE rowid=6');
$layout->load();
checkContract($layout->totals()[1] === null, 'Unknown amount');
$db->query('DELETE FROM erp_contratdet WHERE rowid=6');
$layout->load();
checkContract(isset($layout->invalid($layout->blocks)[1]) && !isset($layout->totals()[1]), 'Missing boundary');
checkContract($layout->save($layout->revision(), 1, $b, true), 'Delete annotation');
$layout->load();
checkContract($layout->save($layout->revision(), 2, $b, true), 'Delete nested annotation');
$marker = function ($qty) {
	return (object) array('product_type' => 9, 'special_code' => 104777, 'qty' => $qty, 'label' => 'Title', 'desc' => '<b>Note</b>');
};
$service = function ($id, $type = 1) {
	return (object) array('product_type' => $type, 'fk_product' => $id, 'qty' => 1);
};
$source = array($marker(1), $service(99, 0), $service(2), $marker(2), $marker(50), $service(3), $marker(98), $marker(99));
checkContract($layout->fromSource($source, true) === null, 'Ambiguous conversion');
checkContract($layout->import($source) === 1 && $layout->import($source) === 1, 'Import and replay');
$layout->load();
checkContract(count($layout->blocks) === 3 && $layout->blocks[3]['first'] === 4 && $layout->blocks[1]['label'] === 'Note', 'Imported structure');
checkContract($layout->totals()[2] === 250.0 && $layout->totals()[3] === 750.0, 'Converted amounts');
$other = new SubtotalContract($db, 1, 3);
checkContract($other->load() && !$other->blocks && !$other->lines && !$other->save($other->revision(), 0, $b, false), 'Entity isolation');
checkContract(count($layout->lines) === 2, 'Native lines unchanged');
$db->query("INSERT INTO erp_contratdet VALUES (8,1,3,'E','',0,2,1),(9,1,4,'F','',-10,3,1)");
$layout->load();
$destination = array('first' => 8, 'last' => 9) + $b;
checkContract($layout->save($layout->revision(), 0, $destination, false, 3), 'Duplicate onto other services');
$layout->load();
checkContract(count($layout->blocks) === 6 && $layout->totals()[4] === -10.0 && $layout->blocks[5]['first'] === 9, 'Children copied');
checkContract($layout->save($layout->revision(), 4, $b, true), 'Remove copied heading');
$layout->load();
checkContract($layout->save($layout->revision(), 6, $b, true), 'Remove copied subtitle');
$layout->load();
checkContract($layout->save($layout->revision(), 3, $destination, false), 'Move group');
$layout->load();
checkContract($layout->blocks[2]['first'] === 9 && $layout->blocks[1]['first'] === 9, 'Children moved');
checkContract(count($layout->lines) === 4, 'Moving groups does not move or create services');
// Exercise the real hook with simulated actors and parent objects.
define('DOL_DOCUMENT_ROOT', __DIR__.'/stubs');
define('DOL_VERSION', '20.0.0');
function dol_include_once($path) { return true; }
function isModEnabled($name) { return in_array($name, array('contract', 'subtotal'), true); }
function checkUserAccessToObject($actor, $features, $id, $table = '') { return $actor->allowed; }
class Contrat
{
	const STATUS_DRAFT = 0;
	public $id = 2;
	public $entity = 3;
	public $socid = 12;
	public $status = 0;
	public function fetch($id) { return $id === $this->id ? 1 : -1; }
}
class Propal
{
	public $element = 'propal';
	public $table_element = 'propal';
	public $id = 15;
	public $socid = 12;
	public $entity = 3;
	public $lines = array();
}
class Commande
{
	public $element = 'commande';
	public $table_element = 'commande';
	public $id = 16;
	public $socid = 12;
	public $entity = 3;
	public $lines = array();
}
$user = new class {
	public $socid = 0;
	public $allowed = true;
	public $denied = '';
	public function hasRight($module, $right) { return $this->denied !== $module.'.'.$right; }
};
require_once __DIR__.'/../class/actions_subtotal.class.php';
$hooks = new ActionsSubtotal($db);
$target = new Contrat();
$action = 'add';
$converted = new SubtotalContract($db, 2, 3);
foreach (array(new Propal(), new Commande()) as $origin) {
	$db->begin();
	$origin->lines = array($marker(1), $service(5), $marker(99), $marker(50));
	$params = array('objFrom' => $origin);
	foreach (array('contrat.creer', 'contrat.lire', $origin->element.'.lire') as $deny) {
		$user->denied = $deny;
		$hooks->createFrom($params, $target, $action, null);
		checkContract($converted->load() && !$converted->blocks, 'Missing permission '.$deny);
	}
	$user->denied = '';
	$user->allowed = false;
	$hooks->createFrom($params, $target, $action, null);
	checkContract($converted->load() && !$converted->blocks, 'Parent denied');
	$user->allowed = true;
	$origin->entity = 2;
	$hooks->createFrom($params, $target, $action, null);
	checkContract($converted->load() && !$converted->blocks, 'Wrong owner');
	$origin->entity = 3;
	checkContract($hooks->createFrom($params, $target, $action, null) === 0, 'Native hook return');
	checkContract($converted->load() && count($converted->blocks) === 2 && array_values($converted->totals()) === array(99.0), 'Native conversion and trailing note');
	$db->rollback();
	checkContract($converted->load() && !$converted->blocks, 'Outer rollback');
}
$db->query('INSERT INTO erp_contrat VALUES (3,3,0)');
$card = new SubtotalContract($db, 3, 3);
checkContract($card->load(), 'Empty contract');
$initial = $card->revision();
$title = $card->insertRow($initial, 1, 'Installation', 0, 0);
checkContract($title > 0 && !$card->insertRow($initial, 1, 'Duplicate', 0, 0), 'First heading and replay');
$db->query("INSERT INTO erp_contratdet VALUES (10,3,1,'Labour','',15,2,1)");
$card->load();
checkContract($card->insertRow($card->revision(), 2, 'Parts', 0, 0), 'Nested heading');
$db->query("INSERT INTO erp_contratdet VALUES (11,3,2,'Material','',25,2,1)");
$card->load();
$sub = $card->insertRow($card->revision(), 98, 'Parts subtotal', 0, 0);
$card->load();
$total = $card->insertRow($card->revision(), 99, 'Installation subtotal', 0, 0);
$card->load();
$note = $card->insertRow($card->revision(), 50, 'Note', 0, $title);
$card->load();
checkContract($note && $card->blocks[$note]['last'] === 0 && $card->totals()[$sub] === 25.0 && $card->totals()[$total] === 40.0, 'Independent card rows');
checkContract(!$card->insertRow($card->revision(), 50, 'Invalid', 0, $total), 'Invalid title refused');
checkContract(!$card->insertRow($card->revision(), 50, 'Invalid', 9, 0), 'Invalid position refused');
ob_start();
subtotalPrintContract($card, $langs, array(10 => 'Labour', 11 => 'Material'), 'contract.php?id=3', true);
$rows = ob_get_clean();
checkContract(strpos($rows, 'Installation') < strpos($rows, 'Labour') && strpos($rows, 'Material') < strpos($rows, 'Parts subtotal') && substr_count($rows, 'data-st-service') === 2, 'Card anchors');
$db->query('INSERT INTO erp_contrat VALUES (4,3,0)');
$db->query("INSERT INTO erp_contratdet VALUES (12,4,1,'Abonnement','',200,2,1)");
$sample = new SubtotalContract($db, 4, 3);
$sample->load();
$heading = $sample->insertRow($sample->revision(), 1, 'EST', 0, 0);
$sample->load();
$closing = $sample->insertRow($sample->revision(), 99, 'Subtotal', 0, 0);
$sample->load();
checkContract($sample->totals()[$closing] === 0.0, 'Empty group after the service');
$revision = $sample->revision();
checkContract(!$sample->moveRow($revision, $heading, -2), 'Reject invalid direction');
checkContract($sample->moveRow($revision, $heading, -1), 'Move heading before service');
checkContract(!$sample->moveRow($revision, $heading, 1), 'Reject stale move');
checkContract($sample->load() && $sample->totals()[$closing] === 200.0, 'Count the enclosed service once');
checkContract(!$sample->moveRow($sample->revision(), $heading, -1), 'No move beyond start');
ob_start();
subtotalPrintContract($sample, $langs, array(12 => 'Abonnement'), 'contract.php?id=4', true);
$html = ob_get_clean();
checkContract(strpos($html, 'EST') < strpos($html, 'Abonnement') && substr_count($html, 'test-token') === 2, 'Position and protected actions');
checkContract($sample->moveRow($sample->revision(), $heading, 1) && $sample->load() && $sample->totals()[$closing] === 0.0, 'Reverse the move');
$db->query('UPDATE erp_contrat SET statut=1 WHERE rowid=3');
checkContract(!$card->moveRow($card->revision(), $title, 1), 'Locked move refused');
checkContract(!$card->insertRow($card->revision(), 50, 'Invalid', 0, 0), 'Locked contract refused');
function getEntity($module) { return '3'; }
function getDolGlobalInt($key) { return $key === 'SUBTOTAL_ALLOW_ADD_BLOCK' ? 1 : 0; }
function dol_buildpath($path, $type) { return $path; }
$cardHooks = new class($db) extends ActionsSubtotal {
	public function printNewFormat(&$object, &$conf, &$langs, $idvar, $contractLayout = null)
	{
		checkContract($contractLayout instanceof SubtotalContract && $idvar === 'id', 'Shared insertion dialog');
		print 'shared-controls';
	}
};
$conf = new stdClass();
$action = 'reopen';
foreach (array('allowed', 'validated', 'read-only', 'external', 'no-access') as $scenario) {
	$user->denied = $scenario === 'read-only' ? 'contrat.creer' : '';
	$user->allowed = $scenario !== 'no-access';
	$user->socid = $scenario === 'external' ? 12 : 0;
	$target->status = $scenario === 'validated' ? 1 : 0;
	ob_start();
	$cardHooks->addMoreActionsButtons(array('context' => 'contractcard'), $target, $action, null);
	$output = ob_get_clean();
	checkContract((strpos($output, 'shared-controls') !== false) === ($scenario === 'allowed'), 'Card buttons '.$scenario);
}
print "OK: contract layout, amounts, isolation, transactions, conversion and read-only rendering.\n";
