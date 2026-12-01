# Application queries and measured MySQL plans

Captured on 2026-12-01 21:41 IST (Asia/Kolkata), MySQL 8.0.40, PHP 8.5.12.

Fixture: 121 users; 12,000 tasks across 120 owners (100 each), with three statuses and increasing creation timestamps. One user has no tasks. Data and plans are produced in a disposable database; the application database is not modified. These are local synthetic measurements, not production benchmarks.

Reproduce from `backend-php`: `php bin/query-plans.php`. This needs temporary database creation/deletion privileges and MySQL 8.0.18+ for EXPLAIN ANALYZE. It rewrites this document with freshly measured plans. Literal values below stand in for the API's bound parameters; application SQL uses native prepared statements. Schema DDL is in `backend-php/database/migrations/001_create_roles.sql` through `004_create_auth_sessions.sql`.

## User tasks by status

TaskRepository::list; GET /api/tasks?status=todo&page=1&limit=20 for user 42.

```sql
SELECT t.* FROM tasks t WHERE t.user_id = 42 AND t.status = 'todo'
ORDER BY t.created_at DESC, t.id DESC LIMIT 20 OFFSET 0;
```

The owner/status prefix narrows the lookup; the remaining columns support reverse ordered traversal. The unfiltered owner list uses idx_tasks_user_created. Selecting t.* still requires fetching task rows.

Actual EXPLAIN output:

```json
[
    {
        "id": 1,
        "select_type": "SIMPLE",
        "table": "t",
        "partitions": null,
        "type": "ref",
        "possible_keys": "idx_tasks_user_created,idx_tasks_user_status_created,idx_tasks_status_created",
        "key": "idx_tasks_user_status_created",
        "key_len": "9",
        "ref": "const,const",
        "rows": 34,
        "filtered": 100,
        "Extra": "Backward index scan"
    }
]
```

Actual EXPLAIN ANALYZE output (times are milliseconds):

```text
-> Limit: 20 row(s)  (cost=11.9 rows=20) (actual time=0.018..0.0538 rows=20 loops=1)
    -> Index lookup on t using idx_tasks_user_status_created (user_id=42, status='todo') (reverse)  (cost=11.9 rows=34) (actual time=0.0174..0.0525 rows=20 loops=1)

```

## Admin tasks with owner information

TaskRepository::list; GET /api/tasks?page=1&limit=20 for an admin.

```sql
SELECT t.*, u.name AS owner_name, u.email AS owner_email
FROM tasks t JOIN users u ON u.id = t.user_id
ORDER BY t.created_at DESC, t.id DESC LIMIT 20 OFFSET 0;
```

idx_tasks_created supports global ordering, while users.PRIMARY supports owner lookup. The status-filtered admin variant uses idx_tasks_status_created. The optimizer can choose a different join/order strategy for other data distributions.

Actual EXPLAIN output:

```json
[
    {
        "id": 1,
        "select_type": "SIMPLE",
        "table": "t",
        "partitions": null,
        "type": "index",
        "possible_keys": "idx_tasks_user_created,idx_tasks_user_status_created",
        "key": "idx_tasks_created",
        "key_len": "16",
        "ref": null,
        "rows": 20,
        "filtered": 100,
        "Extra": "Backward index scan"
    },
    {
        "id": 1,
        "select_type": "SIMPLE",
        "table": "u",
        "partitions": null,
        "type": "eq_ref",
        "possible_keys": "PRIMARY",
        "key": "PRIMARY",
        "key_len": "8",
        "ref": "goqii_explain_test_67236add09832ca4.t.user_id",
        "rows": 1,
        "filtered": 100,
        "Extra": null
    }
]
```

Actual EXPLAIN ANALYZE output (times are milliseconds):

```text
-> Limit: 20 row(s)  (cost=2956 rows=20) (actual time=0.0202..0.0626 rows=20 loops=1)
    -> Nested loop inner join  (cost=2956 rows=20) (actual time=0.0199..0.0617 rows=20 loops=1)
        -> Index scan on t using idx_tasks_created (reverse)  (cost=0.0444 rows=20) (actual time=0.0127..0.0393 rows=20 loops=1)
        -> Single-row index lookup on u using PRIMARY (id=t.user_id)  (cost=0.25 rows=1) (actual time=950e-6..965e-6 rows=1 loops=20)

```

## Task counts per user

AdminRepository::users with counts; GET /api/admin/task-counts?page=1&limit=20.

```sql
SELECT u.id, u.name, COUNT(t.id) AS total_tasks,
SUM(CASE WHEN t.status = 'todo' THEN 1 ELSE 0 END) AS todo_tasks,
SUM(CASE WHEN t.status = 'in-progress' THEN 1 ELSE 0 END) AS in_progress_tasks,
SUM(CASE WHEN t.status = 'done' THEN 1 ELSE 0 END) AS done_tasks
FROM (SELECT id, name FROM users ORDER BY id LIMIT 20 OFFSET 0) u
LEFT JOIN tasks t ON t.user_id = u.id
GROUP BY u.id, u.name ORDER BY u.id;
```

Paginating users before aggregation limits task lookups to 20 owners. The owner/status index covers the task columns used in counting (secondary indexes also contain the primary key). LEFT JOIN preserves users with zero tasks. Materialization, temporary aggregation and sorting of this small user page are expected; they do not mean all users are aggregated first.

Actual EXPLAIN output:

```json
[
    {
        "id": 1,
        "select_type": "PRIMARY",
        "table": "<derived2>",
        "partitions": null,
        "type": "ALL",
        "possible_keys": null,
        "key": null,
        "key_len": null,
        "ref": null,
        "rows": 20,
        "filtered": 100,
        "Extra": "Using temporary; Using filesort"
    },
    {
        "id": 1,
        "select_type": "PRIMARY",
        "table": "t",
        "partitions": null,
        "type": "ref",
        "possible_keys": "idx_tasks_user_created,idx_tasks_user_status_created",
        "key": "idx_tasks_user_status_created",
        "key_len": "8",
        "ref": "u.id",
        "rows": 98,
        "filtered": 100,
        "Extra": "Using index"
    },
    {
        "id": 2,
        "select_type": "DERIVED",
        "table": "users",
        "partitions": null,
        "type": "index",
        "possible_keys": null,
        "key": "PRIMARY",
        "key_len": "8",
        "ref": null,
        "rows": 20,
        "filtered": 100,
        "Extra": null
    }
]
```

Actual EXPLAIN ANALYZE output (times are milliseconds):

```text
-> Sort: u.id, u.`name`  (actual time=1.9..1.9 rows=20 loops=1)
    -> Table scan on <temporary>  (actual time=1.86..1.87 rows=20 loops=1)
        -> Aggregate using temporary table  (actual time=1.86..1.86 rows=20 loops=1)
            -> Nested loop left join  (cost=209 rows=1969) (actual time=0.046..0.555 rows=2000 loops=1)
                -> Table scan on u  (cost=2.59..5.2 rows=20) (actual time=0.0382..0.0403 rows=20 loops=1)
                    -> Materialize  (cost=2.45..2.45 rows=20) (actual time=0.0375..0.0375 rows=20 loops=1)
                        -> Limit: 20 row(s)  (cost=0.455 rows=20) (actual time=0.0086..0.0128 rows=20 loops=1)
                            -> Index scan on users using PRIMARY  (cost=0.455 rows=20) (actual time=0.0084..0.012 rows=20 loops=1)
                -> Covering index lookup on t using idx_tasks_user_status_created (user_id=u.id)  (cost=0.84 rows=98.5) (actual time=0.00259..0.0227 rows=100 loops=20)

```

## Index comparison and limits

For a controlled baseline, the owner/status index was removed only from the disposable database after the measurements above. The same user/status query then produced:

```text
-> Limit: 20 row(s)  (cost=28.4 rows=20) (actual time=0.0131..0.113 rows=20 loops=1)
    -> Filter: (t.`status` = 'todo')  (cost=28.4 rows=33.9) (actual time=0.0125..0.112 rows=20 loops=1)
        -> Index lookup on t using idx_tasks_user_created (user_id=42) (reverse)  (cost=28.4 rows=100) (actual time=0.0106..0.106 rows=58 loops=1)

```

Compare the actual rows read and filter steps with the indexed plan above. This demonstrates the work avoided by the composite predicate index; small timing differences on warm local data should not be treated as reliable speedup claims. No application index changes were necessary after inspecting these plans.

Offset pagination still scans skipped matches as offsets grow. Cursor pagination on (created_at, id) would be a later scaling change. Separate total counts use the same owner/status predicates without the owner join; their cost grows with matching rows. Indexes increase write/storage cost, so no speculative priority/due-date indexes were added. MySQL may scan small tables or choose different indexes as statistics and distributions change.
