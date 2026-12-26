<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/verification.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/processing.php";
require_once __DIR__ . "/../config/fees.php";

enforce_session_timeout($pdo);
date_default_timezone_set("Asia/Manila");

// Security: only logged-in staff reach anything below, including POST actions
if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}

$dashSettings = get_settings($pdo);
$requestCols = db_table_columns($pdo, "requests");
$hasRemarks = in_array("remarks", $requestCols, true)
    && in_array("processed_by", $requestCols, true)
    && in_array("processed_at", $requestCols, true);
$hasFees = in_array("fee_amount", $requestCols, true)
    && in_array("fee_exempt", $requestCols, true)
    && in_array("exemption_code", $requestCols, true)
    && in_array("or_number", $requestCols, true);
$hasReleased = $hasFees
    && in_array("released_at", $requestCols, true)
    && in_array("released_by", $requestCols, true);
$hasGuardian = in_array("guardian_name", $requestCols, true)
    && in_array("guardian_relationship", $requestCols, true)
    && in_array("guardian_contact", $requestCols, true)
    && in_array("guardian_consent_at", $requestCols, true);

function dash_or_duplicate_refs(PDO $pdo, string $orNumber, int $excludeId): array {
    $orNumber = trim($orNumber);
    if ($orNumber === "") {
        return [];
    }
    try {
        $stmt = $pdo->prepare(
            "SELECT request_number FROM requests
             WHERE TRIM(or_number) = ? AND id <> ? AND TRIM(or_number) <> ''
             ORDER BY id DESC LIMIT 5"
        );
        $stmt->execute([$orNumber, $excludeId]);
        return array_values(array_filter(array_map("strval", $stmt->fetchAll(PDO::FETCH_COLUMN))));
    } catch (Throwable $e) {
        error_log("Duplicate OR lookup failed: " . $e->getMessage());
        return [];
    }
}

function dash_redirect_target(string $ref, string $statusFilter, string $typeFilter): string {
    $query = "ref=" . rawurlencode($ref);
    if ($statusFilter !== "all") {
        $query .= "&status=" . rawurlencode($statusFilter);
    }
    if ($typeFilter !== "all") {
        $query .= "&type=" . rawurlencode($typeFilter);
    }
    return "dashboard.php?" . $query;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "update_office_status") {
    check_token();
    $new_status = normalize_office_status((string) ($_POST["office_status"] ?? "open"));
    $new_note = (string) ($_POST["office_note"] ?? "");
    $office_note_defaults = [
        "open" => "Office is currently accepting requests.",
        "limited" => "Limited service today (field duty). You can still submit a request and claim it later.",
        "closed" => "Office is currently closed, but you can still submit a request. Please come again tomorrow.",
    ];
    if (trim($new_note) === "") { $new_note = $office_note_defaults[$new_status] ?? ""; }
    $actor = (string) ($_SESSION["username"] ?? "staff");
    set_office_status($pdo, $new_status, $new_note, $actor);
    $summary = "set office status: " . $new_status . ($new_note !== "" ? " — " . $new_note : "");
    log_action($pdo, mb_substr($summary, 0, 100));
    header("Location: dashboard.php?status_updated=1");
    exit;
}

$ref = strtoupper(trim((string) ($_POST["ref"] ?? $_GET["ref"] ?? "")));
$statusFilter = strtolower(trim((string) ($_GET["status"] ?? "all")));
if (!in_array($statusFilter, ["all", "pending", "approved", "rejected"], true)) {
    $statusFilter = "all";
}
// Document types (keep in step with index.html and api/submit-request.php)
$docLabels = [
    "indigency"  => "Certificate of Indigency",
    "clearance"  => "Barangay Clearance",
    "residency"  => "Certificate of Residency",
    "business"   => "Business Clearance",
    "good_moral" => "Good Moral Character",
    "jobseeker"  => "First-Time Jobseeker",
    "cedula"     => "Cedula Certification",
];
$docShort = [
    "all" => "All types", "indigency" => "Indigency", "clearance" => "Clearance",
    "residency" => "Residency", "business" => "Business", "good_moral" => "Good Moral",
    "jobseeker" => "Jobseeker", "cedula" => "Cedula",
];
$typeFilter = strtolower(trim((string) ($_GET["type"] ?? "all")));
if ($typeFilter !== "all" && !isset($docLabels[$typeFilter])) {
    $typeFilter = "all";
}
function dash_url(string $status, string $type, int $page = 1): string {
    $q = [];
    if ($status !== "all") { $q[] = "status=" . rawurlencode($status); }
    if ($type !== "all") { $q[] = "type=" . rawurlencode($type); }
    if ($page > 1) { $q[] = "page=" . $page; }
    return "dashboard.php" . ($q ? "?" . implode("&", $q) : "");
}
function dash_pager(int $page, int $totalPages, int $total, string $status, string $type): string {
    if ($total === 0) { return ""; }
    $count = $total . " request" . ($total === 1 ? "" : "s");
    $info = '<div class="pager-info">' . ($totalPages > 1 ? "Page " . $page . " of " . $totalPages . " &middot; " : "") . $count . '</div>';
    if ($totalPages <= 1) { return '<nav class="pager">' . $info . '</nav>'; }
    $btn = function (int $n, string $label) use ($status, $type): string {
        return '<a class="pager-btn" href="' . h(dash_url($status, $type, $n)) . '">' . $label . '</a>';
    };
    $out = '<nav class="pager" aria-label="Pages">' . $info . '<div class="pager-row">';
    $out .= $page > 1 ? $btn($page - 1, "&larr; Prev") : '<span class="pager-btn disabled">&larr; Prev</span>';
    $nums = [1, $totalPages];
    for ($i = $page - 2; $i <= $page + 2; $i++) {
        if ($i >= 1 && $i <= $totalPages) { $nums[] = $i; }
    }
    $nums = array_values(array_unique($nums));
    sort($nums);
    $prev = 0;
    foreach ($nums as $n) {
        if ($n - $prev > 1) { $out .= '<span class="pager-gap">&hellip;</span>'; }
        $out .= $n === $page ? '<span class="pager-btn active">' . $n . '</span>' : $btn($n, (string) $n);
        $prev = $n;
    }
    $out .= $page < $totalPages ? $btn($page + 1, "Next &rarr;") : '<span class="pager-btn disabled">Next &rarr;</span>';
    return $out . '</div></nav>';
}
$role = strtolower((string) ($_SESSION["role"] ?? "staff"));

// Admin-only CSV export of the current list filters (never lookup mode).
if (($_GET["export"] ?? "") === "csv") {
    if ($role !== "admin") {
        http_response_code(403);
        exit("Admins only.");
    }
    if ($ref !== "") {
        header("Location: " . dash_url($statusFilter, $typeFilter));
        exit;
    }
    require_once __DIR__ . "/../config/export.php";
    $where = [];
    $params = [];
    if ($statusFilter !== "all") { $where[] = "status = ?"; $params[] = $statusFilter; }
    if ($typeFilter !== "all") { $where[] = "document_type = ?"; $params[] = $typeFilter; }
    $whereSql = $where ? " WHERE " . implode(" AND ", $where) : "";
    try {
        $stmt = $pdo->prepare("SELECT * FROM requests" . $whereSql . " ORDER BY id DESC LIMIT 5000");
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log("Request export failed: " . $e->getMessage());
        http_response_code(500);
        exit("Could not export requests right now.");
    }
    log_action($pdo, "exported requests CSV (" . count($rows) . " rows)");
    csv_send_headers("requests-" . date("Ymd-His") . ".csv");
    $out = fopen("php://output", "w");
    $exportHeader = [
        "request_number", "created_at", "last_name", "first_name", "middle_name",
        "document_type", "purpose", "details", "sex", "birthdate", "address",
        "status", "remarks", "processed_by", "processed_at",
    ];
    if ($hasFees) {
        $exportHeader = array_merge($exportHeader, [
            "fee_amount", "fee_exempt", "exemption_code", "or_number", "released_at", "released_by",
        ]);
    }
    if ($hasGuardian) {
        $exportHeader = array_merge($exportHeader, [
            "guardian_name", "guardian_relationship", "guardian_contact", "guardian_consent_at",
        ]);
    }
    csv_write_row($out, $exportHeader);
    foreach ($rows as $row) {
        $exportRow = [
            $row["request_number"] ?? "",
            $row["created_at"] ?? "",
            $row["last_name"] ?? "",
            $row["first_name"] ?? "",
            $row["middle_name"] ?? "",
            $docLabels[$row["document_type"] ?? ""] ?? ($row["document_type"] ?? ""),
            $row["purpose"] ?? "",
            $row["details"] ?? "",
            $row["sex"] ?? "",
            $row["birthdate"] ?? "",
            $row["address"] ?? "",
            $row["status"] ?? "",
            $row["remarks"] ?? "",
            $row["processed_by"] ?? "",
            $row["processed_at"] ?? "",
        ];
        if ($hasFees) {
            $exportRow = array_merge($exportRow, [
                $row["fee_amount"] ?? "",
                ((int) ($row["fee_exempt"] ?? 0) === 1 ? "Yes" : "No"),
                $row["exemption_code"] ?? "",
                $row["or_number"] ?? "",
                $row["released_at"] ?? "",
                $row["released_by"] ?? "",
            ]);
        }
        if ($hasGuardian) {
            $exportRow = array_merge($exportRow, [
                $row["guardian_name"] ?? "",
                $row["guardian_relationship"] ?? "",
                $row["guardian_contact"] ?? "",
                $row["guardian_consent_at"] ?? "",
            ]);
        }
        csv_write_row($out, $exportRow);
    }
    fclose($out);
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_token();
    $action = (string) ($_POST["action"] ?? "");

    if ($action === "logout") {
        log_action($pdo, "logout");
        auth_destroy_session();
        header("Location: login.php");
        exit;
    }

    if ($action === "revoke_qr") {
        if ($role !== "admin") {
            http_response_code(403);
            exit("Admins only.");
        }
        $requestId = (int) ($_POST["id"] ?? 0);
        $reason = trim((string) ($_POST["revoke_reason"] ?? ""));
        if ($reason === "") {
            $error = "A reason is required to revoke a QR code.";
        } elseif (mb_strlen($reason) > 255) {
            $error = "Revocation reason must be 255 characters or fewer.";
        } elseif (!verification_columns_extended($pdo)) {
            $error = "Run Database Upgrade to enable QR revocation.";
        } else {
            try {
                $stmt = $pdo->prepare(
                    "SELECT * FROM requests WHERE id = ? AND status = 'approved' LIMIT 1"
                );
                $stmt->execute([$requestId]);
                $rev = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$rev || !verification_code_is_valid((string) ($rev["verification_code"] ?? ""))) {
                    $error = "Only approved requests with a QR code can be revoked.";
                } elseif (trim((string) ($rev["verification_revoked_at"] ?? "")) !== "") {
                    $error = "This QR code is already revoked.";
                } else {
                    $upd = $pdo->prepare(
                        "UPDATE requests SET verification_revoked_at = NOW(), verification_revoked_reason = ? WHERE id = ?"
                    );
                    $upd->execute([$reason, $requestId]);
                    verification_tombstone_mark($pdo, (string) $rev["verification_code"], "revoked", $reason, $rev);
                    $revRef = (string) ($rev["request_number"] ?? "");
                    log_action($pdo, "revoked QR code", $revRef);
                    header("Location: dashboard.php?ref=" . rawurlencode($ref !== "" ? $ref : $revRef));
                    exit;
                }
            } catch (Throwable $e) {
                error_log("QR revoke failed: " . $e->getMessage());
                $error = "Could not revoke the QR code. Please try again.";
            }
        }
    }

    if ($action === "update_fee_release") {
        if (!$hasFees) {
            $error = "Run Database Upgrade to enable fee, exemption, OR, and release tracking.";
        } else {
            $requestId = (int) ($_POST["id"] ?? 0);
            try {
                $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? LIMIT 1");
                $stmt->execute([$requestId]);
                $target = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$target || (string) ($target["status"] ?? "") !== "approved") {
                    $error = "Only approved requests can have fee, OR, or release details updated.";
                } else {
                    [$feeClean, $feeErrors] = fee_validate_assignment(
                        $_POST,
                        $dashSettings,
                        (string) ($target["document_type"] ?? "")
                    );
                    if ($feeErrors) {
                        $error = implode(" ", $feeErrors);
                    } else {
                        $actor = (string) ($_SESSION["username"] ?? "staff");
                        $releaseNow = $hasReleased
                            && trim((string) ($target["released_at"] ?? "")) === ""
                            && !empty($_POST["marked_released"]);
                        $setParts = [
                            "fee_amount = ?", "fee_exempt = ?", "exemption_code = ?", "or_number = ?",
                        ];
                        $params = [
                            $feeClean["fee_amount"],
                            $feeClean["fee_exempt"],
                            $feeClean["exemption_code"],
                            $feeClean["or_number"],
                        ];
                        if ($releaseNow) {
                            $setParts[] = "released_at = NOW()";
                            $setParts[] = "released_by = ?";
                            $params[] = $actor;
                        }
                        $params[] = $requestId;
                        $upd = $pdo->prepare(
                            "UPDATE requests SET " . implode(", ", $setParts)
                            . " WHERE id = ? AND status = 'approved'"
                        );
                        $upd->execute($params);

                        $oldFee = ($target["fee_amount"] === null || $target["fee_amount"] === "")
                            ? "" : fee_amount_normalize((string) $target["fee_amount"]);
                        $changed = $oldFee !== $feeClean["fee_amount"]
                            || (int) ($target["fee_exempt"] ?? 0) !== (int) $feeClean["fee_exempt"]
                            || trim((string) ($target["exemption_code"] ?? "")) !== $feeClean["exemption_code"]
                            || trim((string) ($target["or_number"] ?? "")) !== $feeClean["or_number"]
                            || $releaseNow;
                        if ($changed) {
                            $targetRef = $ref !== "" ? $ref : (string) ($target["request_number"] ?? "");
                            $summary = fee_audit_summary($feeClean) . ($releaseNow ? ", released" : "");
                            log_action($pdo, "updated fee/OR/release: " . $summary, $targetRef);
                        }
                        header("Location: " . dash_redirect_target(
                            $ref !== "" ? $ref : (string) ($target["request_number"] ?? ""),
                            $statusFilter,
                            $typeFilter
                        ));
                        exit;
                    }
                }
            } catch (PDOException $e) {
                error_log("Dashboard fee/OR update failed: " . $e->getMessage());
                $error = "Could not update fee, OR, or release details. Please try again.";
            }
        }
    }

    $statuses = ["approve" => "approved", "reject" => "rejected"];

    if (isset($statuses[$action])) {
        $remarks = trim((string) ($_POST["remarks"] ?? ""));
        $requestId = (int) ($_POST["id"] ?? 0);
        $feeClean = null;
        if ($action === "reject" && $remarks === "") {
            $error = "A reason is required when rejecting a request.";
        } elseif (mb_strlen($remarks) > 255) {
            $error = "Remarks must be 255 characters or fewer.";
        } elseif ($action === "approve" && $hasFees) {
            try {
                $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? LIMIT 1");
                $stmt->execute([$requestId]);
                $target = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$target) {
                    $error = "Request not found.";
                } else {
                    [$feeClean, $feeErrors] = fee_validate_assignment(
                        $_POST,
                        $dashSettings,
                        (string) ($target["document_type"] ?? "")
                    );
                    if ($feeErrors) {
                        $error = implode(" ", $feeErrors);
                    }
                }
            } catch (PDOException $e) {
                error_log("Dashboard fee validation failed: " . $e->getMessage());
                $error = "Could not validate fee details. Please try again.";
            }
        }

        if ($error === "") {
            try {
                if ($hasRemarks) {
                    $actor = (string) ($_SESSION["username"] ?? "");
                    $setParts = [
                        "status = ?", "remarks = ?", "processed_by = ?", "processed_at = NOW()",
                    ];
                    $params = [$statuses[$action], $remarks, $actor];
                    if ($hasFees && $statuses[$action] === "approved" && is_array($feeClean)) {
                        $setParts[] = "fee_amount = ?";
                        $setParts[] = "fee_exempt = ?";
                        $setParts[] = "exemption_code = ?";
                        $setParts[] = "or_number = ?";
                        $params[] = $feeClean["fee_amount"];
                        $params[] = $feeClean["fee_exempt"];
                        $params[] = $feeClean["exemption_code"];
                        $params[] = $feeClean["or_number"];
                    }
                    if ($hasReleased && $statuses[$action] === "approved" && !empty($_POST["released_now"])) {
                        $setParts[] = "released_at = NOW()";
                        $setParts[] = "released_by = ?";
                        $params[] = $actor;
                    }
                    $params[] = $requestId;
                    $stmt = $pdo->prepare(
                        "UPDATE requests SET " . implode(", ", $setParts)
                        . " WHERE id = ? AND status = 'pending'"
                    );
                    $stmt->execute($params);
                } else {
                    $stmt = $pdo->prepare(
                        "UPDATE requests SET status = ? WHERE id = ? AND status = 'pending'"
                    );
                    $stmt->execute([$statuses[$action], $requestId]);
                }
                if ($stmt->rowCount() > 0) {
                    $actionText = $statuses[$action];
                    if ($statuses[$action] === "approved") {
                        // Snapshot the Punong Barangay signatory and issue the
                        // verification code/fingerprint while approving.
                        verification_ensure_for_request($pdo, $requestId);
                        if ($hasFees && is_array($feeClean)) {
                            $actionText .= " — " . fee_audit_summary($feeClean);
                            if ($hasReleased && !empty($_POST["released_now"])) {
                                $actionText .= ", released";
                            }
                        }
                    }
                    log_action($pdo, $actionText, $ref);
                }
                header("Location: " . dash_redirect_target($ref, $statusFilter, $typeFilter));
                exit;
            } catch (PDOException $e) {
                error_log("Dashboard status update failed: " . $e->getMessage());
                $error = "Could not update request status. Please try again.";
            }
        }
    }
}

$perPage = 20;
$page = max(1, (int) ($_GET["page"] ?? 1));
$total = 0;
$totalPages = 1;
if ($ref !== "") {
    $stmt = $pdo->prepare("SELECT * FROM requests WHERE request_number = ?");
    $stmt->execute([$ref]);
    $requests = $stmt->fetchAll();
} else {
    $where = [];
    $params = [];
    if ($statusFilter !== "all") { $where[] = "status = ?"; $params[] = $statusFilter; }
    if ($typeFilter !== "all") { $where[] = "document_type = ?"; $params[] = $typeFilter; }
    $whereSql = $where ? " WHERE " . implode(" AND ", $where) : "";
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM requests" . $whereSql);
    $cnt->execute($params);
    $total = (int) $cnt->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;
    $sql = "SELECT * FROM requests" . $whereSql . " ORDER BY id DESC LIMIT " . $perPage . " OFFSET " . $offset;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $requests = $stmt->fetchAll();
}

$token = h(csrf_token());

page_top($ref === "" ? "Requests" : "Request");

$roleBadgeClass = $role === "admin" ? "badge-pending" : "badge-approved";
echo '<div class="session-bar session-top">
  <div class="session-meta">
    <span>Signed in as <strong>' . h($_SESSION["username"]) . '</strong></span>
    <span class="badge ' . $roleBadgeClass . '">' . h($role) . '</span>
  </div>
  <div class="session-actions">
    <a class="nav-btn" href="account.php">My Account</a>
    <form method="post">
      <input type="hidden" name="token" value="' . $token . '">
      <button name="action" value="logout" class="btn-logout">Log out</button>
    </form>
  </div>
</div>';

?>
<?php
$office_state = get_office_status($pdo);
$cur_status = $office_state["status"] ?? "open";
$cur_note = $office_state["note"] ?? "";
$cur_by = $office_state["updated_by"] ?? "";
$cur_at = $office_state["updated_at"] ?? "";
?>
<section class="card" aria-label="Office Availability" style="margin-bottom: 16px;">
  <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:8px; margin-bottom:10px;">
    <div>
      <h3 style="margin:0;">Barangay Office Availability</h3>
      <p style="margin:4px 0 0; font-size:0.9rem; opacity:0.8;">
        Current: <strong><?= htmlspecialchars(strtoupper($cur_status), ENT_QUOTES, "UTF-8") ?></strong>
        <?php if ($cur_at !== ""): ?>
          · Updated <?= htmlspecialchars($cur_at, ENT_QUOTES, "UTF-8") ?>
          <?php if ($cur_by !== ""): ?>by <?= htmlspecialchars($cur_by, ENT_QUOTES, "UTF-8") ?><?php endif; ?>
        <?php endif; ?>
      </p>
      <?php if ($cur_note !== ""): ?>
        <p style="margin:4px 0 0; font-size:0.9rem;">Note shown to residents: <em><?= htmlspecialchars($cur_note, ENT_QUOTES, "UTF-8") ?></em></p>
      <?php endif; ?>
    </div>
    <?php if (isset($_GET["status_updated"]) && $_GET["status_updated"] === "1"): ?>
      <span style="font-size:0.88rem; padding:4px 10px; border-radius:999px; background:#e6f4ea; color:#137333;">
        Status updated
      </span>
    <?php endif; ?>
  </div>
  <form method="POST" style="display:grid; gap:10px;">
    <input type="hidden" name="token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, "UTF-8") ?>">
    <input type="hidden" name="action" value="update_office_status">
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap:10px;">
      <label style="display:grid; gap:4px; font-size:0.9rem;">
        Status
        <select id="office_status" name="office_status" style="padding:8px 10px; border-radius:10px; border:1px solid #d0d7de;">
          <option value="open" <?= $cur_status === "open" ? "selected" : "" ?>>Open (Normal Operations)</option>
          <option value="limited" <?= $cur_status === "limited" ? "selected" : "" ?>>Limited / Field Duty</option>
          <option value="closed" <?= $cur_status === "closed" ? "selected" : "" ?>>Closed</option>
        </select>
      </label>
      <label style="display:grid; gap:4px; font-size:0.9rem;">
        Office Note / Hours
        <input type="text" id="office_note" name="office_note" maxlength="180" value="<?= h($cur_note) ?>" placeholder="e.g., Open 8AM–5PM or Field duty until 1PM" style="padding:8px 10px; border-radius:10px; border:1px solid #d0d7de;">
      </label>
    </div>
    <div>
      <button type="submit" style="padding:9px 14px; border-radius:10px; border:0; cursor:pointer; font-weight:600;">
        Save Office Availability
      </button>
    </div>
  </form>
</section>
<script>
// office_note_v2
(() => {
  const sel = document.getElementById("office_status");
  const note = document.getElementById("office_note");
  if (!sel || !note) return;
  const defaults = {
    open: "Office is currently accepting requests.",
    limited: "Limited service today (field duty). You can still submit a request and claim it later.",
    closed: "Office is currently closed, but you can still submit a request. Please come again tomorrow."
  };
  const hint = () => { note.placeholder = defaults[sel.value] || ""; };
  hint();
  sel.addEventListener("change", () => { note.value = ""; hint(); });
  if (note.form) {
    note.form.addEventListener("submit", e => {
      const t = note.value;
      const closedBad = sel.value === "closed" && /\b(accepting|open)\b/i.test(t);
      const openBad = sel.value === "open" && /\bclosed?\b/i.test(t);
      if ((closedBad || openBad) &&
          !confirm("The status is " + sel.value.toUpperCase() + " but the note says: \"" + t + "\". Save anyway?")) {
        e.preventDefault();
      }
    });
  }
})();
</script>

<?php
echo '<style>
  .toolbar-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 14px;
  }
  .filter-pills {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
  }
  .filter-pill {
    padding: 6px 12px;
    border-radius: 999px;
    border: 1px solid var(--line);
    background: var(--card);
    color: var(--label);
    text-decoration: none;
    font-size: 0.8rem;
    font-weight: 600;
    white-space: nowrap;
  }
  .filter-pill:hover { border-color: var(--accent); color: var(--accent); }
  .filter-pill.active {
    background: var(--accent);
    color: var(--on);
    border-color: var(--accent);
  }
  .req-grid { display: grid; grid-template-columns: 1fr; gap: 14px; }
  @media (min-width: 720px) {
    .req-grid.multi { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  .req-card {
    background: var(--card);
    border: 1px solid var(--line-soft);
    border-radius: 12px;
    padding: 18px 20px;
    box-shadow: var(--shadow);
  }
  .req-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 8px;
  }
  .req-num {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--accent);
    white-space: nowrap;
  }
  .badge {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    white-space: nowrap;
    flex-shrink: 0;
  }
  .badge-pending { background: rgba(198,138,18,0.14); color: var(--gold); border: 1px solid rgba(198,138,18,0.35); }
  .badge-approved { background: rgba(22,163,74,0.14); color: #15803d; border: 1px solid rgba(22,163,74,0.35); }
  .badge-rejected { background: var(--bad-bg); color: var(--bad); border: 1px solid var(--bad-line); }
  .req-doc { font-size: 0.74rem; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; color: var(--gold); margin-bottom: 4px; }
  .req-name { font-weight: 700; font-size: 1rem; margin-bottom: 3px; overflow-wrap: anywhere; }
  .req-meta { font-size: 0.86rem; color: var(--label); line-height: 1.45; overflow-wrap: anywhere; }
  .req-target.overdue { color: var(--bad); font-weight: 700; }
  .req-remarks { margin-top: 8px; padding: 8px 10px; border-radius: 8px; background: var(--surface-soft); border: 1px solid var(--line-soft); font-size: 0.86rem; overflow-wrap: anywhere; }
  .req-remark-field { display:block; width:100%; padding:9px 11px; border:1px solid var(--line); border-radius:8px; font:inherit; font-size:0.88rem; }
  .fee-form-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:8px 10px; margin:8px 0; }
  .fee-form-grid label { display:grid; gap:4px; font-size:0.8rem; font-weight:600; color:var(--label); }
  .fee-form-grid input, .fee-form-grid select { width:100%; padding:8px 10px; border:1px solid var(--line); border-radius:8px; font:inherit; font-size:0.86rem; background:var(--card); color:var(--ink); }
  .fee-check-line { display:flex; align-items:flex-start; gap:8px; font-size:0.82rem; margin:6px 0; cursor:pointer; }
  .fee-check-line input { width:auto; margin-top:3px; }
  .actions { display: flex; gap: 10px; margin-top: 14px; }
  @media (max-width: 520px) {
    .actions { flex-direction: column; }
  }
  .actions button { flex: 1; }
  .reject { background: var(--bad); color: #fff; }
  .reject:hover { background: #991b1b; }
  .btn-scan { background: var(--surface-soft); color: var(--accent); border: 1px solid var(--line); }
  .btn-scan:hover { background: var(--card); border-color: var(--accent); }
  .btn-outline {
    display: inline-block;
    margin-top: 12px;
    padding: 8px 14px;
    border-radius: 8px;
    border: 1px solid var(--line);
    color: var(--accent);
    text-decoration: none;
    font-size: 0.86rem;
    font-weight: 600;
  }
  .btn-outline:hover { border-color: var(--accent); background: var(--surface-soft); }
  .session-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 20px;
    padding: 14px 18px;
    background: var(--card);
    border: 1px solid var(--line-soft);
    border-radius: 12px;
    box-shadow: var(--shadow);
  }
  .session-meta {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.88rem;
    color: var(--label);
  }
  .btn-logout {
    background: var(--card);
    color: var(--label);
    border: 1px solid var(--line);
  }
  .btn-logout:hover { border-color: var(--bad); color: var(--bad); background: var(--bad-bg); }
  .empty { text-align: center; color: var(--label); padding: 12px 0; margin: 0; }
  #reader { margin-top: 12px; border-radius: 10px; overflow: hidden; }
  .session-top { position: sticky; top: 0; z-index: 50; margin-top: 0; margin-bottom: 14px; padding: 6px 10px; flex-wrap: nowrap; gap: 8px; }
  .session-top .session-meta { font-size: 0.78rem; gap: 6px; min-width: 0; }
  .session-top .badge { font-size: 0.62rem; padding: 2px 8px; }
  .session-actions {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    gap: 6px;
    flex: 0 0 auto;
    width: 6.9rem;
    margin-left: auto;
  }
  .session-actions form { margin: 0; }
  .session-actions .nav-btn,
  .session-actions .btn-logout {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    min-height: 0;
    padding: 6px 10px;
    font-size: 0.8rem;
    line-height: 1.2;
    white-space: nowrap;
    text-align: center;
    box-sizing: border-box;
  }
  @media (max-width: 360px) {
    .session-top { padding: 6px 8px; gap: 6px; }
    .session-top .session-meta { font-size: 0.74rem; }
    .session-actions { width: 6.4rem; gap: 5px; }
    .session-actions .nav-btn,
    .session-actions .btn-logout { padding: 6px 6px; font-size: 0.76rem; }
  }
  .pager { margin: 14px 0; text-align: center; }
  .pager-info { font-size: 0.85rem; color: var(--label); margin-bottom: 8px; }
  .pager-row { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px; }
  .pager-btn { display: inline-block; padding: 8px 12px; min-width: 40px; border-radius: 10px; border: 1px solid var(--line); background: var(--card); color: var(--label); text-decoration: none; font-weight: 600; font-size: 0.85rem; box-sizing: border-box; }
  a.pager-btn:hover { border-color: var(--accent); color: var(--accent); }
  .pager-btn.active { background: var(--accent); color: var(--on); border-color: var(--accent); }
  .pager-btn.disabled { opacity: 0.4; }
  .pager-gap { padding: 8px 2px; color: var(--label); }
</style>';

if ($error !== "") {
    echo '<p class="error">' . h($error) . '</p>';
}

if ($ref === "") {
    echo '<div class="toolbar-row">';
    echo '<div class="filter-pills">';
    foreach (["all" => "All", "pending" => "Pending", "approved" => "Approved", "rejected" => "Rejected"] as $key => $label) {
        $activeClass = $statusFilter === $key ? "filter-pill active" : "filter-pill";
        $href = dash_url($key, $typeFilter);
        echo '<a class="' . $activeClass . '" href="' . $href . '">' . h($label) . '</a>';
    }
    echo '</div>';
    if ($role === "admin") {
        echo '<div class="filter-pills">';
        echo '<a class="nav-btn" href="admin.php">Staff &amp; Settings</a>';
        $exportUrl = dash_url($statusFilter, $typeFilter);
        $exportUrl .= (strpos($exportUrl, "?") === false ? "?" : "&") . "export=csv";
        echo '<a class="nav-btn" href="' . h($exportUrl) . '" onclick="return confirm(\'Export contains resident personal data. Store it securely and delete when no longer needed. Continue?\')">Export CSV</a>';
        echo '</div>';
    }
    echo '<div class="filter-pills">';
    echo '<a class="nav-btn" href="release-log.php">Daily Release Log</a>';
    echo '<a class="nav-btn" href="new-request.php">+ New walk-in request</a>';
    echo '<a class="nav-btn" href="../flyer.php" target="_blank" rel="noopener">Print flyer</a>';
    echo '</div>';
    echo '</div>';

    echo '<div class="filter-pills" style="margin-bottom:14px;">';
    foreach ($docShort as $key => $label) {
        $activeClass = $typeFilter === $key ? "filter-pill active" : "filter-pill";
        echo '<a class="' . $activeClass . '" href="' . h(dash_url($statusFilter, $key)) . '">' . h($label) . '</a>';
    }
    echo '</div>';

    echo '<section class="group-card">
      <h2 class="group-title">Lookup Request</h2>
      <div class="grid-2">
        <div>
          <span class="field-label">Claim Stub QR Code</span>
          <button type="button" id="scan" class="btn-scan" style="width:100%;">Scan QR code</button>
          <span class="hint">Requires HTTPS and camera permission.</span>
          <div id="reader"></div>
        </div>
        <form method="get">
          <label>
            <span class="field-label">Or enter request number</span>
            <input name="ref" placeholder="IND-20261216-AB12CD" required>
          </label>
          <div class="actions-row">
            <button>Find request</button>
          </div>
        </form>
      </div>
    </section>';
} else {
    echo '<div class="toolbar-row"><a class="nav-btn" href="dashboard.php">&larr; Back to all requests</a></div>';
}

echo '<section class="group-card">';
$heading = $ref !== ""
    ? "Matching Request"
    : ($statusFilter === "all" ? "Recent Requests" : ucfirst($statusFilter) . " Requests");
echo '<h2 class="group-title">' . h($heading) . '</h2>';
$pagerHtml = $ref === "" ? dash_pager($page, $totalPages, $total, $statusFilter, $typeFilter) : "";
echo $pagerHtml;

if (!$requests) {
    echo $ref === "" ? '<p class="empty">No matching requests found.</p>' : '<p class="empty">No request has that number.</p>';
} else {
    $gridClass = ($ref === "" && count($requests) > 1) ? "req-grid multi" : "req-grid";
    echo '<div class="' . $gridClass . '">';
    foreach ($requests as $r) {
        $name = implode(" ", array_filter([$r["first_name"], preg_match('/^(n[\/.]?a\.?|none|no middle name|wala|[-.]+)$/i', trim((string) $r["middle_name"])) ? "" : $r["middle_name"], $r["last_name"]]));
        $status = strtolower((string) ($r["status"] ?? "pending"));
        $badgeClass = in_array($status, ["pending", "approved", "rejected"], true) ? "badge-" . $status : "badge-pending";
        $details = trim((string) ($r["details"] ?? ""));
        $purposeLine = trim((string) ($r["purpose"] ?? "")) . ($details !== "" ? " — " . $details : "");
        $docLabel = $docLabels[(string) ($r["document_type"] ?? "indigency")] ?? "Certificate of Indigency";
        $bits = [];
        $sexText = trim((string) ($r["sex"] ?? ""));
        if ($sexText !== "") { $bits[] = $sexText; }
        if (!empty($r["birthdate"]) && $r["birthdate"] !== "0000-00-00") {
            $bdObj = new DateTime($r["birthdate"]);
            $bits[] = "Born " . $bdObj->format("M j, Y") . " (" . $bdObj->diff(new DateTime("today"))->y . " yrs)";
        }
        $personLine = $bits ? '<br>' . h(implode(" · ", $bits)) : "";

        $targetInfo = processing_target_info(
            $dashSettings,
            (string) ($r["created_at"] ?? ""),
            (string) ($r["document_type"] ?? ""),
            $status
        );
        $targetHtml = "";
        if ($targetInfo["date"] !== "") {
            $targetHtml = '<div class="req-meta req-target' . ($targetInfo["overdue"] ? " overdue" : "") . '" style="margin-top:5px; font-size:0.78rem;">Target release: '
                . h($targetInfo["en"]) . ' — ' . h($targetInfo["display"])
                . ($targetInfo["overdue"] ? ' · OVERDUE' : '') . '</div>';
        }

        echo '<article class="req-card">
            <div class="req-head">
                <strong class="req-num">' . h($r["request_number"]) . '</strong>
                <span class="badge ' . $badgeClass . '">' . h($status) . '</span>
            </div>
            <div class="req-doc">' . h($docLabel) . '</div>
            <div class="req-name">' . h($name) . '</div>
            <div class="req-meta">' . h($r["address"]) . $personLine . '<br>Purpose: ' . h($purposeLine) . '</div>
            ' . $targetHtml;

        if ($hasGuardian) {
            $guardianName = trim((string) ($r["guardian_name"] ?? ""));
            if ($guardianName !== "") {
                $guardianBits = [$guardianName];
                $guardianRel = trim((string) ($r["guardian_relationship"] ?? ""));
                if ($guardianRel !== "") { $guardianBits[] = "(" . $guardianRel . ")"; }
                $guardianContact = trim((string) ($r["guardian_contact"] ?? ""));
                if ($guardianContact !== "") { $guardianBits[] = "· " . $guardianContact; }
                $guardianConsentAt = trim((string) ($r["guardian_consent_at"] ?? ""));
                if ($guardianConsentAt !== "") { $guardianBits[] = "· consent " . $guardianConsentAt; }
                echo '<div class="req-meta" style="margin-top:5px; font-size:0.82rem;"><strong>Parent/Guardian:</strong> ' . h(implode(" ", $guardianBits)) . '</div>';
            }
        }

        $remarks = trim((string) ($r["remarks"] ?? ""));
        $processedBy = trim((string) ($r["processed_by"] ?? ""));
        $processedAt = trim((string) ($r["processed_at"] ?? ""));
        if ($remarks !== "") {
            echo '<div class="req-remarks"><strong>Remarks:</strong> ' . h($remarks) . '</div>';
        }
        if ($status !== "pending" && ($processedBy !== "" || $processedAt !== "")) {
            $processedBits = [];
            if ($processedBy !== "") { $processedBits[] = "by " . $processedBy; }
            if ($processedAt !== "") { $processedBits[] = $processedAt; }
            echo '<div class="req-meta" style="margin-top:5px; font-size:0.78rem;">Processed ' . h(implode(" · ", $processedBits)) . '</div>';
        }

        $feeDisplay = ($hasFees && $status !== "rejected") ? fee_request_display($r, $dashSettings) : null;
        $orNumberVal = trim((string) ($r["or_number"] ?? ""));
        $releasedAtVal = trim((string) ($r["released_at"] ?? ""));
        $releasedByVal = trim((string) ($r["released_by"] ?? ""));
        $dupOrRefs = ($hasFees && $orNumberVal !== "")
            ? dash_or_duplicate_refs($pdo, $orNumberVal, (int) $r["id"]) : [];
        $sched = fee_schedule_for($dashSettings, (string) ($r["document_type"] ?? ""));
        if ($hasFees && $feeDisplay) {
            $feeBits = [];
            if ($feeDisplay["en"] !== "") { $feeBits[] = h($feeDisplay["en"]); }
            if ($orNumberVal !== "") { $feeBits[] = "OR No.: " . h($orNumberVal); }
            if ($releasedAtVal !== "" || $releasedByVal !== "") {
                $relText = trim($releasedAtVal . ($releasedByVal !== "" ? " by " . $releasedByVal : ""));
                $feeBits[] = "Released: " . h($relText);
            }
            if ($feeBits) {
                echo '<div class="req-meta" style="margin-top:5px; font-size:0.82rem;">' . implode(" · ", $feeBits) . '</div>';
            }
            if ($dupOrRefs) {
                echo '<div class="req-remarks" style="border-color:#f2d18b;background:#fff6e0;color:#8a5300;"><strong>Duplicate OR warning:</strong> also used on '
                    . h(implode(", ", $dupOrRefs)) . '. Allowed when one OR covers multiple documents.</div>';
            }
        }

        if ($ref !== "" && $status === "pending") {
            $postFee = ($_SERVER["REQUEST_METHOD"] === "POST"
                && (string) ($_POST["action"] ?? "") === "approve"
                && (int) ($_POST["id"] ?? 0) === (int) $r["id"]) ? $_POST : null;
            $pendingFeeExempt = $postFee ? !empty($postFee["fee_exempt"]) : false;
            $pendingFeeAmount = $postFee
                ? (string) ($postFee["fee_amount"] ?? $sched["amount"])
                : ($sched["free"] ? "0.00" : $sched["amount"]);
            $pendingExemption = $postFee ? strtoupper(trim((string) ($postFee["exemption_code"] ?? ""))) : "";
            $pendingOr = $postFee ? trim((string) ($postFee["or_number"] ?? "")) : "";
            echo '<form method="post" style="margin-top:14px;">
                <input type="hidden" name="token" value="' . $token . '">
                <input type="hidden" name="id" value="' . (int) $r["id"] . '">
                <input type="hidden" name="ref" value="' . h($ref) . '">
                <label style="display:block; margin-bottom:9px;">
                  <span class="field-label">Remark for resident</span>
                  <input type="text" name="remarks" maxlength="255" class="req-remark-field" placeholder="e.g., Ready for pickup after 2 working days; bring a valid ID">
                  <span class="hint">Required when rejecting.</span>
                </label>';
            if ($hasFees) {
                $feeOptions = fee_exemptions_options($dashSettings);
                echo '<div class="fee-form-grid">
                  <label>Fee amount (PHP)
                    <input type="number" name="fee_amount" min="0" max="99999.99" step="0.01" value="' . h($pendingFeeAmount) . '" aria-label="Fee amount">
                  </label>
                  <label>Exemption reason
                    <select name="exemption_code" aria-label="Exemption reason" onchange="var c=this.form.querySelector(\'input[name=fee_exempt]\'); if(c){c.checked=this.value!==\'\';}">
                      <option value="">— Not exempt —</option>';
                foreach ($feeOptions as $opt) {
                    $optCode = (string) $opt["code"];
                    echo '<option value="' . h($optCode) . '"' . ($pendingExemption === $optCode ? " selected" : "")
                        . '>' . h($optCode . " — " . (string) $opt["en"]) . '</option>';
                }
                echo '</select>
                  </label>
                  <label>OR number (optional)
                    <input type="text" name="or_number" maxlength="40" value="' . h($pendingOr) . '" placeholder="Official receipt no." aria-label="OR number">
                  </label>
                </div>
                <label class="fee-check-line">
                  <input type="checkbox" name="fee_exempt" value="1"' . ($pendingFeeExempt ? " checked" : "") . '>
                  <span>Waive fee (exempt) — stores PHP 0.00; no OR required.</span>
                </label>';
                if ($hasReleased) {
                    echo '<label class="fee-check-line">
                      <input type="checkbox" name="released_now" value="1">
                      <span>Released to resident now (records release time and your username).</span>
                    </label>';
                }
                echo '<p class="hint" style="margin:2px 0 8px;">Fee auto-filled from Barangay Settings. One OR may cover multiple documents; duplicate OR numbers only warn.</p>';
            }
            echo '<div class="actions" style="margin-top:0;">
                  <button name="action" value="approve" onclick="return confirm(\'Approve this request?\')">Approve</button>
                  <button name="action" value="reject" class="reject" onclick="return confirm(\'Reject this request?\')">Reject</button>
                  <a class="btn-outline" href="edit-certificate.php?id=' . (int) $r["id"] . '">Edit details</a>
                </div>
            </form>';
        }

        if ($status === "approved") {
            if ($hasFees) {
                $curExempt = (int) ($r["fee_exempt"] ?? 0) === 1;
                $curFeeAmount = $curExempt
                    ? $sched["amount"]
                    : (($r["fee_amount"] === null || $r["fee_amount"] === "")
                        ? $sched["amount"]
                        : fee_amount_normalize((string) $r["fee_amount"]));
                if ($curFeeAmount === "") { $curFeeAmount = "0.00"; }
                $curCode = strtoupper(trim((string) ($r["exemption_code"] ?? "")));
                $curOr = trim((string) ($r["or_number"] ?? ""));
                $feeOptions = fee_exemptions_options($dashSettings);
                echo '<details style="margin-top:10px;">
                  <summary style="cursor:pointer;font-size:0.82rem;font-weight:700;color:var(--accent);">Release / fee &amp; OR</summary>
                  <form method="post" style="margin-top:8px;">
                    <input type="hidden" name="token" value="' . $token . '">
                    <input type="hidden" name="action" value="update_fee_release">
                    <input type="hidden" name="id" value="' . (int) $r["id"] . '">
                    <input type="hidden" name="ref" value="' . h($ref !== "" ? $ref : (string) $r["request_number"]) . '">
                    <div class="fee-form-grid">
                      <label>Fee amount (PHP)
                        <input type="number" name="fee_amount" min="0" max="99999.99" step="0.01" value="' . h($curFeeAmount) . '" aria-label="Fee amount">
                      </label>
                      <label>Exemption reason
                        <select name="exemption_code" aria-label="Exemption reason" onchange="var c=this.form.querySelector(\'input[name=fee_exempt]\'); if(c){c.checked=this.value!==\'\';}">
                          <option value="">— Not exempt —</option>';
                foreach ($feeOptions as $opt) {
                    $optCode = (string) $opt["code"];
                    echo '<option value="' . h($optCode) . '"' . ($curCode === $optCode ? " selected" : "")
                        . '>' . h($optCode . " — " . (string) $opt["en"]) . '</option>';
                }
                echo '</select>
                      </label>
                      <label>OR number (optional)
                        <input type="text" name="or_number" maxlength="40" value="' . h($curOr) . '" placeholder="Official receipt no." aria-label="OR number">
                      </label>
                    </div>
                    <label class="fee-check-line">
                      <input type="checkbox" name="fee_exempt" value="1"' . ($curExempt ? " checked" : "") . '>
                      <span>Waive fee (exempt) — stores PHP 0.00; no OR required.</span>
                    </label>';
                if ($hasReleased && $releasedAtVal === "") {
                    echo '<label class="fee-check-line">
                      <input type="checkbox" name="marked_released" value="1">
                      <span>Mark as released now (records release time and your username).</span>
                    </label>';
                } elseif ($hasReleased && $releasedAtVal !== "") {
                    echo '<p class="hint" style="margin:2px 0 8px;">Released ' . h($releasedAtVal)
                        . ($releasedByVal !== "" ? " by " . h($releasedByVal) : "") . '.</p>';
                }
                echo '<button type="submit" style="padding:8px 14px;border-radius:8px;border:0;font-weight:700;cursor:pointer;">Save fee / OR</button>
                  </form>
                </details>';
            }
            echo '<a class="btn-outline" href="edit-certificate.php?id=' . (int) $r["id"] . '">Edit details</a>';
            echo '<a class="btn-outline" href="certificate.php?id=' . (int) $r["id"] . '">Print certificate</a>';
            if ($role === "admin" && verification_columns_extended($pdo)
                && verification_code_is_valid((string) ($r["verification_code"] ?? ""))) {
                $revokedAt = trim((string) ($r["verification_revoked_at"] ?? ""));
                if ($revokedAt !== "") {
                    echo '<div class="req-remarks" style="border-color:var(--bad-line);"><strong>QR revoked:</strong> '
                        . h($revokedAt) . (trim((string) ($r["verification_revoked_reason"] ?? "")) !== ""
                            ? ' — ' . h((string) $r["verification_revoked_reason"]) : '') . '</div>';
                } else {
                    echo '<details style="margin-top:10px;">
                        <summary style="cursor:pointer;font-size:0.82rem;font-weight:700;color:var(--bad);">Revoke QR code</summary>
                        <form method="post" style="margin-top:8px;" onsubmit="return confirm(\'Revoke this certificate QR code? It will show Revoked on verify.php.\')">
                          <input type="hidden" name="token" value="' . $token . '">
                          <input type="hidden" name="action" value="revoke_qr">
                          <input type="hidden" name="id" value="' . (int) $r["id"] . '">
                          <input type="hidden" name="ref" value="' . h($ref) . '">
                          <label style="display:block; margin-bottom:6px;">
                            <span class="field-label">Reason for revoking</span>
                            <input type="text" name="revoke_reason" maxlength="255" required class="req-remark-field" placeholder="e.g., Issued in error or reported lost">
                          </label>
                          <button class="reject" style="padding:7px 12px;border-radius:8px;border:0;font-weight:700;cursor:pointer;">Revoke QR</button>
                        </form>
                      </details>';
                }
            }
        }

        echo '<a class="btn-outline" href="claim-stub.php?id=' . (int) $r["id"] . '">Print claim stub</a>';

        echo '</article>';
    }
    echo '</div>';
}
echo $pagerHtml;
echo '</section>';


if ($ref === "") {
?>
<script src="../assets/vendor/html5-qrcode.min.js?v=20261225"></script>
<script>
  const button = document.getElementById("scan");

  button.onclick = () => {
    if (!window.Html5Qrcode) {
      alert("The scanner did not load. Check your internet connection or enter the request number manually.");
      return;
    }
    button.disabled = true;
    let done = false;

    new Html5Qrcode("reader").start(
      { facingMode: "environment" },
      { fps: 10, qrbox: 220 },
      text => {
        if (done) return;
        done = true;
        location.href = "dashboard.php?ref=" + encodeURIComponent(text.trim());
      }
    ).catch(() => {
      button.disabled = false;
      alert("Could not open the camera. Use https://, allow camera access, or search by request number.");
    });
  };
</script>
<script id="new-req">
(() => {
  let known = null, active = Date.now();
  ["click","keydown","touchstart","scroll"].forEach(t => addEventListener(t, () => active = Date.now(), {passive:true}));
  async function check() {
    if (document.hidden || Date.now() - active > 600000) return;
    if (Number(new URLSearchParams(location.search).get("page") || 1) > 1) return;
    try {
      const res = await fetch(location.href, {cache:"no-store"});
      const doc = new DOMParser().parseFromString(await res.text(), "text/html");
      const refs = doc.body.textContent.match(/IND-[0-9]{8}-[A-Z0-9]{6}/g) || [];
      if (!known) { known = new Set(refs); return; }
      if (refs.some(r => !known.has(r)) && !document.getElementById("new-banner")) {
        const b = document.createElement("button");
        b.id = "new-banner";
        b.type = "button";
        b.textContent = "New request, tap to refresh";
        b.style.cssText = "position:fixed;left:16px;right:16px;bottom:16px;z-index:999;padding:14px;border:0;border-radius:12px;background:#156936;color:#fff;font-weight:700";
        b.onclick = () => location.href = location.pathname + location.search;
        document.body.appendChild(b);
      }
    } catch (e) {}
  }
  check();
  setInterval(check, 30000);
})();
</script>
<?php
}
page_bottom();
