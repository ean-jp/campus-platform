<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

/**
 * Categories (P2).
 *   GET   /api/v1/admin/categories
 *   POST  /api/v1/admin/categories          { name, sort_order? }
 *   PATCH /api/v1/admin/categories/{id}     { name?, sort_order?, is_active? }
 *
 * Categories are switched off (is_active = 0), never deleted: products point at them.
 * The slug is made from the name once, and stays the same when the category is renamed,
 * so links like browse.html?category=food keep working.
 */
final class CategoryController extends AdminBase
{
    private const SELECT =
        "SELECT c.id, c.name, c.slug, c.sort_order, c.is_active,
                (SELECT COUNT(*) FROM items i WHERE i.category_id = c.id AND i.status <> 'deleted') AS item_count
           FROM categories c";

    public function index(): void
    {
        $this->admin();
        $rows = $this->all(self::SELECT . ' ORDER BY c.sort_order, c.name');
        $this->ok(array_map([$this, 'shape'], $rows));
    }

    public function store(): void
    {
        $this->admin();
        $this->requireCsrf();
        $in = $this->input();

        $name = $this->validName($in['name'] ?? '', 0);
        $order = $this->validOrder($in['sort_order'] ?? null, (int) $this->value('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories'));

        $slug = $this->slugFor($name);
        $this->db->prepare('INSERT INTO categories (name, slug, sort_order, is_active) VALUES (?, ?, ?, 1)')
                 ->execute([$name, $slug, $order]);
        $id = (int) $this->db->lastInsertId();
        $this->ok($this->shape($this->one(self::SELECT . ' WHERE c.id = ?', [$id])), 201);
    }

    public function update(array $p): void
    {
        $this->admin();
        $this->requireCsrf();
        $id = $this->idParam($p);
        $cat = $this->one('SELECT id, name, is_active FROM categories WHERE id = ?', [$id]);
        if (!$cat) {
            $this->fail(404, 'NOT_FOUND', 'That category was not found.');
        }
        $in = $this->input();
        $set = [];
        $args = [];

        if (array_key_exists('name', $in)) {
            $set[] = 'name = ?';
            $args[] = $this->validName($in['name'], $id);
        }
        if (array_key_exists('sort_order', $in)) {
            $set[] = 'sort_order = ?';
            $args[] = $this->validOrder($in['sort_order'], 0);
        }
        if (array_key_exists('is_active', $in)) {
            $active = self::bool($in['is_active']);
            if (!$active && (int) $cat['is_active'] === 1) {
                $others = (int) $this->value('SELECT COUNT(*) FROM categories WHERE is_active = 1 AND id <> ?', [$id]);
                if ($others === 0) {
                    $this->fail(409, 'LAST_ACTIVE', 'At least one category must stay active.');
                }
            }
            $set[] = 'is_active = ?';
            $args[] = $active ? 1 : 0;
        }
        if (!$set) {
            $this->invalid(['name' => 'Nothing to update.']);
        }
        $args[] = $id;
        // column names above are fixed strings, never taken from the request
        $this->db->prepare('UPDATE categories SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($args);
        $this->ok($this->shape($this->one(self::SELECT . ' WHERE c.id = ?', [$id])));
    }

    // ---------------------------------------------------------------- checks

    private function validName(mixed $raw, int $exceptId): string
    {
        $name = self::str($raw);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $this->invalid(['name' => 'Enter a name (2 to 80 characters).']);
        }
        if ($this->value('SELECT 1 FROM categories WHERE name = ? AND id <> ?', [$name, $exceptId])) {
            $this->invalid(['name' => 'A category with this name already exists.']);
        }
        return $name;
    }

    private function validOrder(mixed $raw, int $default): int
    {
        if ($raw === null || $raw === '') {
            return $default;
        }
        $s = self::str($raw);
        if (!ctype_digit($s) || (int) $s > 999) {
            $this->invalid(['sort_order' => 'Use a whole number from 0 to 999.']);
        }
        return (int) $s;
    }

    private function slugFor(string $name): string
    {
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
        if ($base === '') {
            $this->invalid(['name' => 'Use at least one letter or number in the name.']);
        }
        $slug = $base;
        for ($n = 2; $this->value('SELECT 1 FROM categories WHERE slug = ?', [$slug]); $n++) {
            $slug = $base . '-' . $n;
        }
        return $slug;
    }

    private function shape(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'name' => $r['name'], 'slug' => $r['slug'],
            'sort_order' => (int) $r['sort_order'], 'is_active' => (bool) $r['is_active'],
            'item_count' => (int) $r['item_count'],
        ];
    }
}
