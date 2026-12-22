<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/export.php";
require_once __DIR__ . "/../config/settings.php";

enforce_session_timeout($pdo);

if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}
if (($_SESSION["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Admins only.");
}

make_log_table($pdo);

function logs_valid_date(string $value): bool {
    $dt = DateTime::createFromFormat("!Y-m-d", $value);
    return $dt !== false && $dt->format("Y-m-d") === $value;
}

$username = trim((string) ($_GET["username"] ?? ""));
$action = trim((string) ($_GET["action"] ?? ""));
$refFilter = strtoupper(trim((string) ($_GET["request_number"] ?? "")));
$from = trim((string) ($_GET["from"] ?? ""));
$to = trim((string) ($_GET["to"] ?? ""));
$username = mb_substr($username, 0, 50);
$action = mb_substr($action, 0, 100);
$refFilter = mb_substr($refFilter, 0, 32);
if (!logs_valid_date($from)) { $from = ""; }
if (!logs_valid_date($to)) { $to = ""; }

$where = [];
$params = [];
if ($username !== "") { $where[] = "username LIKE ?"; $params[] = "%" . $username . "%"; }
if ($action !== "") { $where[] = "action LIKE ?"; $params[] = "%" . $action . "%"; }
if ($refFilter !== "") { $where[] = "request_number LIKE ?"; $params[] = "%" . $refFilter . "%"; }
if ($from !== "") { $where[] = "created_at >= ?"; $params[] = $from . " 00:00:00"; }
if ($to !== "") {
    $nextDay = (new DateTime($to))->modify("+1 day")->format("Y-m-d");
    $where[] = "created_at < ?";
    $params[] = $nextDay . " 00:00:00";
}
$whereSql = $where ? " WHERE " . implode(" AND ", $where) : "";

$baseParams = [];
if ($username !== "") { $baseParams["username"] = $username; }
if ($action !== "") { $baseParams["action"] = $action; }
if ($refFilter !== "") { $baseParams["request_number"] = $refFilter; }
if ($from !== "") { $baseParams["from"] = $from; }
if ($to !== "") { $baseParams["to"] = $to; }

if (($_GET["export"] ?? "") === "csv") {
    $stmt = $pdo->prepare("SELECT * FROM logs" . $whereSql . " ORDER BY id DESC LIMIT 5000");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    log_action($pdo, "exported activity log (" . count($rows) . " rows)");
    csv_send_headers("activity-" . date("Ymd-His") . ".csv");
    $out = fopen("php://output", "w");
    csv_write_row($out, ["id", "created_at", "username", "action", "request_number", "prev_hash", "entry_hash"]);
    foreach ($rows as $row) {
        csv_write_row($out, [
            $row["id"] ?? "",
            $row["created_at"] ?? "",
            $row["username"] ?? "",
            $row["action"] ?? "",
            $row["request_number"] ?? "",
            $row["prev_hash"] ?? "",
            $row["entry_hash"] ?? "",
        ]);
    }
    fclose($out);
    exit;
}

$auditSettings = get_settings($pdo);
$auditChain = audit_chain_verify($pdo, (string) ($auditSettings["audit_chain_anchor"] ?? ""));

// Download the current chain head digest for off-site anchoring.
if (($_GET["digest"] ?? "") === "1") {
    log_action($pdo, "downloaded audit head digest");
    $auditChain = audit_chain_verify($pdo, (string) ($auditSettings["audit_chain_anchor"] ?? ""));
    $digest = [
        "generated_at" => date("c"),
        "chain_ok" => $auditChain["ok"] ? "yes" : "no",
        "head_id" => (string) $auditChain["head_id"],
        "head_hash" => $auditChain["head_hash"],
        "hashed_rows" => (string) $auditChain["hashed"],
        "legacy_rows" => (string) $auditChain["legacy"],
        "trimmed_anchor_verified" => $auditChain["trimmed"] ? "yes" : "no",
        "anchor_hash" => (string) ($auditSettings["audit_chain_anchor"] ?? ""),
        "reason" => (string) $auditChain["reason"],
    ];
    header("Content-Type: text/plain; charset=UTF-8");
    header("Content-Disposition: attachment; filename=\"audit-head-" . date("Ymd-His") . ".txt\"");
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    foreach ($digest as $key => $value) {
        echo $key . "=" . $value . "\n";
    }
    exit;
}

$perPage = 50;
$page = max(1, (int) ($_GET["page"] ?? 1));
$cnt = $pdo->prepare("SELECT COUNT(*) FROM logs" . $whereSql);
$cnt->execute($params);
$total = (int) $cnt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
$stmt = $pdo->prepare(
    "SELECT * FROM logs" . $whereSql . " ORDER BY id DESC LIMIT " . $perPage . " OFFSET " . $offset
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

function logs_url(array $params, int $page = 1): string {
    if ($page > 1) { $params["page"] = $page; }
    return "logs.php" . ($params ? "?" . http_build_query($params) : "");
}
$exportParams = $baseParams;
$exportParams["export"] = "csv";
$exportUrl = logs_url($exportParams);
$hasFilters = (bool) $baseParams;

page_top("Activity Log");
?>
<style>
  .filters { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; align-items: end; }
  @media (max-width: 760px) { .filters { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
  @media (max-width: 480px) { .filters { grid-template-columns: 1fr; } }
  .filters input { padding: 8px 10px; font-size: 0.86rem; }
  .filters .field-label { font-size: 0.76rem; }
  .toolbar { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
  .toolbar-links { display: flex; gap: 8px; flex-wrap: wrap; }
  .log-card { padding: 10px 0; border-bottom: 1px solid var(--line-soft); }
  .log-card:last-child { border-bottom: 0; }
  .log-line { font-size: 0.9rem; line-height: 1.45; overflow-wrap: anywhere; }
  .log-ref { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-weight: 700; color: var(--accent); font-size: 0.84rem; }
  .log-time { display: block; margin-top: 3px; font-size: 0.76rem; color: var(--label); }
  .pager-row { display: flex; justify-content: center; gap: 6px; flex-wrap: wrap; margin-top: 16px; }
  .pager-btn { display: inline-block; padding: 8px 12px; min-width: 40px; border-radius: 10px; border: 1px solid var(--line); background: var(--card); color: var(--label); text-decoration: none; font-weight: 600; font-size: 0.85rem; box-sizing: border-box; text-align: center; }
  a.pager-btn:hover { border-color: var(--accent); color: var(--accent); }
  .pager-btn.active { background: var(--accent); color: var(--on); border-color: var(--accent); }
  .count-note { font-size: 0.84rem; color: var(--label); margin: 0 0 8px; }
  .csv-note { font-size: 0.78rem; color: var(--label); margin-top: 10px; }
  .chain-ok { color: #166534; }
  .chain-bad { color: #b91c1c; }
  .chain-hash { display: block; margin-top: 6px; padding: 8px 10px; border-radius: 8px; background: var(--surface-soft, #f1f5f1); border: 1px solid var(--line); font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.74rem; overflow-wrap: anywhere; }
  .empty { text-align: center; color: var(--label); font-size: 0.9rem; padding: 10px 0; margin: 0; }
</style>

<div class="toolbar">
  <div class="toolbar-links">
    <a class="nav-btn" href="admin.php">&larr; Back to admin</a>
    <a class="nav-btn" href="dashboard.php">Requests</a>
  </div>
  <?php if ($total > 0): ?>
    <a class="nav-btn" href="<?= h($exportUrl) ?>" onclick="return confirm('CSV export may contain staff names and audit details. Store it securely. Continue?')">Export CSV (<?= $total <= 5000 ? $total : "first 5000" ?>)</a>
  <?php endif; ?>
</div>

<section class="group-card" aria-label="Audit chain integrity">
  <h2 class="group-title">Tamper-evident Audit Chain</h2>
  <?php if ($auditChain["ok"]): ?>
    <p class="count-note chain-ok" style="font-weight:700;">Chain intact — <?= (int) $auditChain["hashed"] ?> hashed row(s), <?= (int) $auditChain["legacy"] ?> legacy row(s) before hashing began.</p>
  <?php else: ?>
    <p class="count-note chain-bad" style="font-weight:700;">Chain BROKEN<?= $auditChain["broken_id"] !== null ? " at row #" . (int) $auditChain["broken_id"] : "" ?> — <?= h($auditChain["reason"]) ?></p>
  <?php endif; ?>
  <?php if ($auditChain["head_hash"] !== ""): ?>
    <p class="count-note" style="margin-bottom:4px;">Chain head: row #<?= (int) $auditChain["head_id"] ?><?= $auditChain["trimmed"] ? " (older rows trimmed by retention; anchor verified)" : "" ?></p>
    <code class="chain-hash"><?= h($auditChain["head_hash"]) ?></code>
  <?php elseif ($auditChain["ok"]): ?>
    <p class="count-note">No hashed activity rows yet. New activity will start the chain automatically.</p>
  <?php endif; ?>
  <div style="margin-top:10px;"><a class="nav-btn" href="logs.php?digest=1">Download current head digest</a></div>
  <p class="csv-note">Each new activity row stores the previous row's hash and its own SHA-256 hash over the row's id, staff, action, request reference, timestamp, previous hash, and its own hash. Editing or deleting a row inside the chain changes the hash verification result. Legacy rows created before hashing are reported as a prefix. <a href="retention.php">Data retention</a> can purge old rows while preserving the chain anchor. Save downloaded head digests off-site as an extra anchor.</p>
</section>

<section class="group-card">
  <h2 class="group-title">Filter Activity</h2>
  <form method="get" action="logs.php" class="filters">
    <label>
      <span class="field-label">Staff username</span>
      <input name="username" value="<?= h($username) ?>" maxlength="50" placeholder="e.g., admin">
    </label>
    <label>
      <span class="field-label">Action contains</span>
      <input name="action" value="<?= h($action) ?>" maxlength="100" placeholder="e.g., password">
    </label>
    <label>
      <span class="field-label">Request number</span>
      <input name="request_number" value="<?= h($refFilter) ?>" maxlength="32" placeholder="IND-...">
    </label>
    <label>
      <span class="field-label">From date</span>
      <input type="date" name="from" value="<?= h($from) ?>">
    </label>
    <label>
      <span class="field-label">To date</span>
      <input type="date" name="to" value="<?= h($to) ?>">
    </label>
    <div style="grid-column: 1 / -1; display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
      <button type="submit" style="padding:8px 16px; font-size:0.88rem;">Apply filters</button>
      <?php if ($hasFilters): ?><a class="nav-btn" href="logs.php">Clear filters</a><?php endif; ?>
    </div>
  </form>
</section>

<section class="group-card">
  <h2 class="group-title">Activity Log</h2>
  <?php if ($total === 0): ?>
    <p class="empty">No activity matches these filters.</p>
  <?php else: ?>
    <p class="count-note">
      Showing <?= $offset + 1 ?>–<?= min($offset + $perPage, $total) ?> of <?= $total ?> entries
      <?php if ($totalPages > 1): ?> · Page <?= $page ?> of <?= $totalPages ?><?php endif; ?>
    </p>
    <?php foreach ($logs as $log): $reqNum = trim((string) ($log["request_number"] ?? "")); ?>
      <div class="log-card">
        <div class="log-line">
          <strong><?= h($log["username"] ?? "") ?></strong> <?= h($log["action"] ?? "") ?>
          <?php if ($reqNum !== ""): ?><span class="log-ref"><?= h($reqNum) ?></span><?php endif; ?>
        </div>
        <small class="log-time">#<?= (int) $log["id"] ?> · <?= h($log["created_at"] ?? "") ?></small>
      </div>
    <?php endforeach; ?>
    <?php if ($totalPages > 1): ?>
      <nav class="pager-row" aria-label="Activity log pages">
        <?php if ($page > 1): ?><a class="pager-btn" href="<?= h(logs_url($baseParams, 1)) ?>">&laquo; First</a><?php endif; ?>
        <?php if ($page > 1): ?><a class="pager-btn" href="<?= h(logs_url($baseParams, $page - 1)) ?>">&larr; Prev</a><?php endif; ?>
        <span class="pager-btn active"><?= $page ?> / <?= $totalPages ?></span>
        <?php if ($page < $totalPages): ?><a class="pager-btn" href="<?= h(logs_url($baseParams, $page + 1)) ?>">Next &rarr;</a><?php endif; ?>
        <?php if ($page < $totalPages): ?><a class="pager-btn" href="<?= h(logs_url($baseParams, $totalPages)) ?>">Last &raquo;</a><?php endif; ?>
      </nav>
    <?php endif; ?>
    <p class="csv-note">CSV export includes at most 5000 matching rows and may contain staff usernames and audit details. Store exports securely.</p>
  <?php endif; ?>
</section>
<?php
page_bottom();
