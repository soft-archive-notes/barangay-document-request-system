<?php
// Single source of truth for the capstone's Barangay Clearance scope.
// The public form, API, dashboard, two tracking/verification pages, and the
// certificate all read these values so the flow cannot drift apart.

function clearance_document_type(): string {
    return "clearance";
}

function clearance_title(): string {
    return "Barangay Clearance";
}

function clearance_certificate_title(): string {
    return "BARANGAY CLEARANCE";
}

function clearance_min_age(): int {
    return 18;
}

function clearance_purposes(): array {
    return [
        "Employment",
        "Government transaction",
        "ID application",
        "Travel",
        "Other",
    ];
}
