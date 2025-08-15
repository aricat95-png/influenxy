<?php

namespace App\Models;

/**
 * Base Model
 * 
 * Abstract base class for all models providing common database operations
 * Uses Fat-Free Framework's DB\SQL class for database interactions
 */
abstract class BaseModel
{
    protected \DB\SQL $db;
    protected string $table;
    protected array $fillable = [];
    protected array $hidden = [];
    protected array $casts = [];

    public function __construct()
    {
        $this->db = \Base::instance()->get('DB');
    }

    /**
     * Find a record by ID
     */
    public function find(int $id): ?array
    {
        $result = $this->db->exec(
            "SELECT * FROM {$this->table} WHERE id = ? LIMIT 1",
            [$id]
        );
        
        return $result ? $this->transformRecord($result[0]) : null;
    }

    /**
     * Find all records with optional conditions
     */
    public function findAll(array $conditions = [], ?string $orderBy = 'id DESC', int $limit = null, int $offset = 0): array
    {
        $sql = "SELECT * FROM {$this->table}";
        $params = [];

        if (!empty($conditions)) {
            $whereClauses = [];
            foreach ($conditions as $field => $value) {
                if (is_array($value)) {
                    $placeholders = str_repeat('?,', count($value) - 1) . '?';
                    $whereClauses[] = "{$field} IN ({$placeholders})";
                    $params = array_merge($params, $value);
                } else {
                    $whereClauses[] = "{$field} = ?";
                    $params[] = $value;
                }
            }
            $sql .= " WHERE " . implode(' AND ', $whereClauses);
        }

        if ($orderBy) {
            $sql .= " ORDER BY {$orderBy}";
        }

        if ($limit) {
            $sql .= " LIMIT {$limit}";
            if ($offset > 0) {
                $sql .= " OFFSET {$offset}";
            }
        }

        $results = $this->db->exec($sql, $params);
        
        return array_map([$this, 'transformRecord'], $results);
    }

    /**
     * Find first record matching conditions
     */
    public function findWhere(array $conditions): ?array
    {
        $results = $this->findAll($conditions, null, 1);
        return $results ? $results[0] : null;
    }

    /**
     * Create a new record
     */
    public function create(array $data): array
    {
        $data = $this->filterFillable($data);
        $data = $this->applyCasts($data, 'set');

        $fields = array_keys($data);
        $placeholders = str_repeat('?,', count($fields) - 1) . '?';
        
        $sql = "INSERT INTO {$this->table} (" . implode(',', $fields) . ") VALUES ({$placeholders})";
        
        $this->db->exec($sql, array_values($data));
        $id = $this->db->lastInsertId();
        
        return $this->find($id);
    }

    /**
     * Update a record
     */
    public function update(int $id, array $data): ?array
    {
        $data = $this->filterFillable($data);
        $data = $this->applyCasts($data, 'set');

        if (empty($data)) {
            return $this->find($id);
        }

        $setClauses = [];
        foreach (array_keys($data) as $field) {
            $setClauses[] = "{$field} = ?";
        }

        $sql = "UPDATE {$this->table} SET " . implode(',', $setClauses) . " WHERE id = ?";
        $params = array_merge(array_values($data), [$id]);
        
        $this->db->exec($sql, $params);
        
        return $this->find($id);
    }

    /**
     * Delete a record
     */
    public function delete(int $id): bool
    {
        $result = $this->db->exec("DELETE FROM {$this->table} WHERE id = ?", [$id]);
        return $result > 0;
    }

    /**
     * Count records with optional conditions
     */
    public function count(array $conditions = []): int
    {
        $sql = "SELECT COUNT(*) as count FROM {$this->table}";
        $params = [];

        if (!empty($conditions)) {
            $whereClauses = [];
            foreach ($conditions as $field => $value) {
                $whereClauses[] = "{$field} = ?";
                $params[] = $value;
            }
            $sql .= " WHERE " . implode(' AND ', $whereClauses);
        }

        $result = $this->db->exec($sql, $params);
        return (int) $result[0]['count'];
    }

    /**
     * Execute raw SQL query
     */
    public function query(string $sql, array $params = []): array
    {
        $results = $this->db->exec($sql, $params);
        return array_map([$this, 'transformRecord'], $results);
    }

    /**
     * Begin database transaction
     */
    public function beginTransaction(): void
    {
        $this->db->begin();
    }

    /**
     * Commit database transaction
     */
    public function commit(): void
    {
        $this->db->commit();
    }

    /**
     * Rollback database transaction
     */
    public function rollback(): void
    {
        $this->db->rollback();
    }

    /**
     * Filter data to only include fillable fields
     */
    protected function filterFillable(array $data): array
    {
        if (empty($this->fillable)) {
            return $data;
        }

        return array_intersect_key($data, array_flip($this->fillable));
    }

    /**
     * Transform record before returning (apply casts and hide fields)
     */
    protected function transformRecord(array $record): array
    {
        // Apply casts
        $record = $this->applyCasts($record, 'get');

        // Hide sensitive fields
        foreach ($this->hidden as $field) {
            unset($record[$field]);
        }

        return $record;
    }

    /**
     * Apply data type casts
     */
    protected function applyCasts(array $data, string $direction): array
    {
        foreach ($this->casts as $field => $type) {
            if (!isset($data[$field])) {
                continue;
            }

            switch ($type) {
                case 'int':
                case 'integer':
                    $data[$field] = (int) $data[$field];
                    break;
                
                case 'float':
                case 'double':
                    $data[$field] = (float) $data[$field];
                    break;
                
                case 'bool':
                case 'boolean':
                    if ($direction === 'set') {
                        $data[$field] = $data[$field] ? 1 : 0;
                    } else {
                        $data[$field] = (bool) $data[$field];
                    }
                    break;
                
                case 'json':
                    if ($direction === 'set') {
                        $data[$field] = is_string($data[$field]) ? $data[$field] : json_encode($data[$field]);
                    } else {
                        $data[$field] = is_string($data[$field]) ? json_decode($data[$field], true) : $data[$field];
                    }
                    break;
                
                case 'datetime':
                    if ($direction === 'set' && !is_string($data[$field])) {
                        $data[$field] = date('Y-m-d H:i:s', is_int($data[$field]) ? $data[$field] : strtotime($data[$field]));
                    }
                    break;
            }
        }

        return $data;
    }

    /**
     * Get table name
     */
    public function getTable(): string
    {
        return $this->table;
    }
}
