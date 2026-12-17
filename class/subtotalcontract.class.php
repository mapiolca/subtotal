<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Layout attached to a previously authorized contract. Depth 0 is a note before a service, -1 a trailing note.
 * Standalone card rows use first=0, last=preceding service (0 at start).
 * Their depth stores the historical Subtotal quantity code (1..9, 50, 91..99).
 * @phpstan-type Block array{first:int,last:int,depth:int,label:string}
 * @phpstan-type Service object{rowid:int|string,description:?string,label:?string,total_ht:numeric-string|float|int|null,fk_product:int|string|null,qty:numeric-string|float|int}
 */
class SubtotalContract
{
	/** @var DoliDB */
	private $db;
	/** @var int */
	private $id;
	/** @var int */
	private $entity;
	/** @var array<int,Service> Native order, indexed by contract line ID. */
	public $lines = array();
	/** @var array<int,Block> */
	public $blocks = array();

	public function __construct(DoliDB $db, int $id, int $entity)
	{
		$this->db = $db;
		$this->id = $id;
		$this->entity = $entity;
	}

	/** Lock the parent before reading the layout during a draft mutation. */
	public function load(bool $lock = false): bool
	{
		$db = $this->db;
		$where = ' WHERE entity = '.$this->entity.' AND fk_contrat = '.$this->id;
		if ($this->id <= 0 || $this->entity <= 0) {
			return false;
		}
		if ($lock) {
			$res = $db->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'contrat WHERE rowid = '.$this->id
				.' AND entity = '.$this->entity.' AND statut = 0 FOR UPDATE');
			if (!$res || !$db->fetch_object($res)) {
				return false;
			}
		}
		$sql = 'SELECT d.rowid, d.description, d.label, d.total_ht, d.fk_product, d.qty'
			.' FROM '.MAIN_DB_PREFIX.'contratdet d INNER JOIN '.MAIN_DB_PREFIX.'contrat c ON c.rowid = d.fk_contrat'
			.' WHERE c.entity = '.$this->entity.' AND c.rowid = '.$this->id.' ORDER BY d.rang, d.rowid';
		$res = $db->query($sql.($lock ? ' FOR UPDATE' : ''));
		if (!$res) {
			return false;
		}
		$this->lines = array();
		while (is_object($row = $db->fetch_object($res))) {
			$this->lines[(int) $row->rowid] = $row;
		}
		$res = $db->query('SELECT rowid, fk_first, fk_last, depth, label FROM '.MAIN_DB_PREFIX.'subtotal_contract'
			.$where.' ORDER BY rowid'.($lock ? ' FOR UPDATE' : ''));
		if (!$res) {
			return false;
		}
		$this->blocks = array();
		while (is_object($row = $db->fetch_object($res))) {
			$this->blocks[(int) $row->rowid] = array('first' => (int) $row->fk_first, 'last' => (int) $row->fk_last,
				'depth' => (int) $row->depth, 'label' => (string) $row->label);
		}
		return true;
	}

	public function revision(): string
	{
		return hash('sha256', serialize(array($this->entity, $this->id, $this->lines, $this->blocks)));
	}

	/**
	 * Insert a single card row at a service boundary, including before the first service.
	 * @return int New annotation ID, or zero on stale/invalid input or storage failure.
	 */
	public function insertRow(string $revision, int $code, string $label, int $rank, int $under): int
	{
		$db = $this->db;
		if (trim($label) === '' || $rank < 0 || !in_array($code, array_merge(range(1, 9), array(50), range(91, 99)), true)
			|| !$db->begin()) {
			return 0;
		}
		if (!$this->load(true) || !hash_equals($this->revision(), $revision) || $rank > count($this->lines) + 1) {
			$db->rollback();
			return 0;
		}
		$keys = array_keys($this->lines);
		$anchor = $keys[($rank ?: count($keys) + 1) - 2] ?? 0;
		if ($under > 0) {
			$title = $this->blocks[$under] ?? null;
			if (!$title || $title['depth'] < 1 || $title['depth'] > 9 || isset($this->invalid($this->blocks)[$under])) {
				$db->rollback();
				return 0;
			}
			$anchor = $title['first'] ? ($keys[array_search($title['first'], $keys, true) - 1] ?? 0) : $title['last'];
		}
		$row = array('first' => 0, 'last' => $anchor, 'depth' => $code, 'label' => $label);
		$id = $this->write($row) ? (int) $db->last_insert_id(MAIN_DB_PREFIX.'subtotal_contract') : 0;
		if ($id <= 0 || !$db->commit()) {
			$db->rollback();
			return 0;
		}
		return $id;
	}

	/**
	 * Reject missing, reversed or crossing boundaries, including after native reordering.
	 * @param array<int,Block> $blocks
	 * @return array<int,bool> Invalid IDs
	 */
	public function invalid(array $blocks): array
	{
		$pos = array_flip(array_keys($this->lines));
		$bad = array();
		$ends = array();
		$starts = array();
		foreach ($blocks as $id => $b) {
			if (!$b['first']) {
				if ($b['last'] && !isset($pos[$b['last']])) {
					$bad[$id] = true;
				}
				continue;
			}
			$first = $pos[$b['first']] ?? -1;
			$last = $pos[$b['last']] ?? -1;
			if ($first < 0 || $last < $first || $b['depth'] < -1 || $b['depth'] > 9 || trim($b['label']) === ''
				|| ($b['depth'] <= 0 && $first !== $last)) {
				$bad[$id] = true;
			} elseif ($b['depth'] > 0) {
				$starts[$first][$id] = $b['depth'];
				$ends[$id] = $last;
			}
		}
		ksort($starts);
		$stack = array();
		foreach ($starts as $start => $levels) {
			asort($levels);
			foreach ($levels as $id => $depth) {
				foreach ($stack as $level => $parent) {
					if ($ends[$parent] < $start) {
						unset($stack[$level]);
					} elseif ($level >= $depth || $ends[$parent] < $ends[$id]) {
						$bad[$parent] = $bad[$id] = true;
					}
				}
				$stack[$depth] = $id;
			}
		}
		return $bad;
	}

	/**
	 * @return array<int,float|null> Null means at least one amount is unavailable.
	 */
	public function totals(): array
	{
		$bad = $this->invalid($this->blocks);
		$totals = $starts = $open = $markers = array();
		foreach ($this->blocks as $id => $block) {
			if (!$block['first'] && !isset($bad[$id])) {
				$markers[$block['last']][$id] = $block['depth'];
			} elseif ($block['depth'] > 0 && !isset($bad[$id])) {
				$starts[$block['first']][] = $id;
			}
		}
		foreach ($this->lines as $key => $line) {
			foreach ($starts[$key] ?? array() as $id) {
				$open[$id] = 0.0;
			}
			foreach ($open as $id => $value) {
				$open[$id] = $value !== null && is_numeric($line->total_ht) ? $value + (float) $line->total_ht : null;
				if ($this->blocks[$id]['last'] === $key) {
					$totals[$id] = $open[$id] === null ? null : (float) price2num($open[$id], 'MT');
					unset($open[$id]);
				}
			}
		}
		// Each level counts native amounts once, independently of other subtotals.
		$sums = array_fill(1, 9, 0.0);
		foreach (array(0 => null) + $this->lines as $key => $line) {
			if ($line !== null) {
				foreach ($sums as $level => $sum) {
					$sums[$level] = $sum !== null && is_numeric($line->total_ht) ? $sum + (float) $line->total_ht : null;
				}
			}
			foreach ($markers[$key] ?? array() as $id => $code) {
				if ($code === 50) {
					continue;
				}
				$level = $code > 90 ? 100 - $code : $code;
				if ($code > 90) {
					$totals[$id] = isset($sums[$level]) ? (float) price2num($sums[$level], 'MT') : null;
				}
				for ($i = $level; $i <= 9; $i++) {
					$sums[$i] = 0.0;
				}
			}
		}
		return $totals;
	}

	/** @param Block $block */
	private function write(array $block, int $id = 0): bool
	{
		$label = $this->db->escape($block['label']);
		$first = (int) $block['first'];
		$last = (int) $block['last'];
		$depth = (int) $block['depth'];
		if ($id) {
			$sql = 'UPDATE '.MAIN_DB_PREFIX.'subtotal_contract SET fk_first = '.$first.', fk_last = '.$last
				.', depth = '.$depth.", label = '".$label."' WHERE rowid = ".$id.' AND entity = '.$this->entity.' AND fk_contrat = '.$this->id;
		} else {
			$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'subtotal_contract (entity, fk_contrat, fk_first, fk_last, depth, label)'
				.' VALUES ('.$this->entity.', '.$this->id.', '.$first.', '.$last.', '.$depth.", '".$label."')";
		}
		return (bool) $this->db->query($sql);
	}

	/**
	 * Move/copy child headings and notes by the same offset for equal-size ranges.
	 * Resizing edits only the chosen boundaries. No native service is ever copied.
	 * @param Block $block
	 * @return array<int,Block> Positive keys update existing annotations, others insert.
	 */
	private function relocate(int $id, int $copy, array $block): array
	{
		$changes = array($id => $block);
		$old = $this->blocks[$copy ?: $id] ?? null;
		if (!$old || !$old['first'] || $old['depth'] <= 0 || $block['depth'] <= 0 || isset($this->invalid($this->blocks)[$copy ?: $id])) {
			return $changes;
		}
		$keys = array_keys($this->lines);
		$pos = array_flip($keys);
		if (!isset($pos[$old['first']], $pos[$old['last']], $pos[$block['first']], $pos[$block['last']])) {
			return $changes;
		}
		$shift = $pos[$block['first']] - $pos[$old['first']];
		if ($shift !== $pos[$block['last']] - $pos[$old['last']] || (!$copy && !$shift)) {
			return $changes;
		}
		foreach ($this->blocks as $key => $child) {
			if (($child['depth'] > 0 && $child['depth'] <= $old['depth'])
				|| !isset($pos[$child['first']], $pos[$child['last']])
				|| $pos[$child['first']] < $pos[$old['first']] || $pos[$child['last']] > $pos[$old['last']]
				|| $pos[$child['first']] > $pos[$child['last']]) {
				continue;
			}
			$child['first'] = $keys[$pos[$child['first']] + $shift];
			$child['last'] = $keys[$pos[$child['last']] + $shift];
			if ($child['depth'] > 0) {
				$child['depth'] += $block['depth'] - $old['depth'];
			}
			$changes[$copy ? -$key : $key] = $child;
		}
		return $changes;
	}

	/** Move one independent row across the adjacent service, keeping native ranks intact. */
	public function moveRow(string $revision, int $id, int $direction): bool
	{
		$row = $this->blocks[$id] ?? null;
		if (!$row || $row['first'] || !in_array($direction, array(-1, 1), true) || !hash_equals($this->revision(), $revision)) {
			return false;
		}
		$anchors = array_merge(array(0), array_keys($this->lines));
		$index = array_search($row['last'], $anchors, true);
		if ($index === false || !isset($anchors[$index + $direction])) {
			return false;
		}
		$row['last'] = $anchors[$index + $direction];
		return $this->save($revision, $id, $row, false);
	}

	/**
	 * The controller checks permissions and CSRF. Recheck draft state and membership under lock.
	 * @param Block $block
	 */
	public function save(string $revision, int $id, array $block, bool $delete, int $copy = 0): bool
	{
		$db = $this->db;
		if (!$db->begin()) {
			return false;
		}
		$ok = $this->load(true) && hash_equals($this->revision(), $revision)
			&& ($id === 0 ? !$delete : isset($this->blocks[$id]))
			&& (!$copy || (!$id && isset($this->blocks[$copy])));
		if ($ok && $delete) {
			$ok = $db->query('DELETE FROM '.MAIN_DB_PREFIX.'subtotal_contract WHERE entity = '.$this->entity
				.' AND fk_contrat = '.$this->id.' AND rowid = '.$id);
		} elseif ($ok && $id && !$this->blocks[$id]['first']) {
			$row = $this->blocks[$id];
			$row['last'] = $block['last'];
			$ok = $row === $block && (!$row['last'] || isset($this->lines[$row['last']])) && $this->write($row, $id);
		} elseif ($ok) {
			$changes = $this->relocate($id, $copy, $block);
			$next = $changes + $this->blocks;
			$ok = $block['first'] > 0 && $changes && !array_intersect_key($changes, $this->invalid($next));
			foreach ($changes as $key => $change) {
				if (!$ok || !$this->write($change, $key > 0 ? $key : 0)) {
					$ok = false;
					break;
				}
			}
		}
		if (!$ok || !$db->commit()) {
			$db->rollback();
			return false;
		}
		return true;
	}

	/**
	 * Match the services copied by contrat/card.php in insertion order. Empty groups
	 * disappear. Closing a parent also closes any still-open descendants.
	 * @param array<int,CommonObjectLine> $source
	 * @return array<int,Block>|null Null on ambiguous mapping.
	 */
	public function fromSource(array $source, bool $products)
	{
		$targets = $this->lines;
		ksort($targets);
		$ids = array_keys($targets);
		$offset = 0;
		$blocks = $open = array();
		foreach ($source as $line) {
			if (TSubtotal::isTitle($line) || TSubtotal::isSubtotal($line)) {
				$depth = (int) TSubtotal::getNiveau($line);
				foreach ($open as $level => $item) {
					if ($level >= $depth) {
						if ($item['start'] < $offset) {
							$blocks[] = array('first' => $ids[$item['start']], 'last' => $ids[$offset - 1],
								'depth' => $level, 'label' => $item['label']);
						}
						unset($open[$level]);
					}
				}
				if (TSubtotal::isTitle($line)) {
					$label = trim((string) ($line->label ?? ''));
					$open[$depth] = array('start' => $offset, 'label' => dol_string_nohtmltag($label !== '' ? $label : (string) (!empty($line->desc) ? $line->desc : $line->description)));
				}
			} elseif (TSubtotal::isFreeText($line)) {
				$anchor = $ids[$offset] ?? $ids[$offset - 1] ?? 0;
				if ($anchor) {
					$blocks[] = array('first' => $anchor, 'last' => $anchor, 'depth' => isset($ids[$offset]) ? 0 : -1,
						'label' => dol_string_nohtmltag((string) (!empty($line->desc) ? $line->desc : (!empty($line->description) ? $line->description : ($line->label ?? '')))));
				}
			} elseif ((int) $line->product_type === 1 || ($products && (int) $line->product_type === 0)) {
				$target = $targets[$ids[$offset] ?? 0] ?? null;
				if (!$target || (int) $target->fk_product !== (int) $line->fk_product || (float) $target->qty !== (float) $line->qty) {
					return null;
				}
				$offset++;
			}
		}
		foreach ($open as $level => $item) {
			if ($item['start'] < $offset) {
				$blocks[] = array('first' => $ids[$item['start']], 'last' => $ids[$offset - 1],
					'depth' => $level, 'label' => $item['label']);
			}
		}
		return $offset === count($ids) && !$this->invalid($blocks) ? $blocks : null;
	}

	/**
	 * Inside the native creation transaction. Never overwrite an existing layout.
	 * @param array<int,CommonObjectLine> $source
	 * @return int 1 success, 0 ambiguous source skipped, -1 database failure.
	 */
	public function import(array $source): int
	{
		if (!$this->load(true)) {
			return -1;
		}
		if ($this->blocks) {
			return 1;
		}
		$blocks = $this->fromSource($source, (bool) getDolGlobalString('CONTRACT_SUPPORT_PRODUCTS'));
		if ($blocks === null) {
			return 0;
		}
		foreach ($blocks as $block) {
			if (!$this->write($block)) {
				return -1;
			}
		}
		return 1;
	}
}
