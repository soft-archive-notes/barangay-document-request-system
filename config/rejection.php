<?php

function clearance_rejection_templates(): array {
    return [
        "missing_documents" => [
            "label" => "Missing supporting documents / Kulang na mga dokumento",
            "message" => "Please submit the missing supporting documents. / Mangyaring isumite ang mga kulang na dokumento.",
        ],
        "incorrect_information" => [
            "label" => "Incorrect information / Maling impormasyon",
            "message" => "Please correct the information in your request. / Mangyaring itama ang impormasyon sa iyong kahilingan.",
        ],
        "requirements_not_met" => [
            "label" => "Requirements not met / Hindi natugunan ang mga kinakailangan",
            "message" => "This request does not meet the Barangay Clearance requirements. Please contact the barangay office. / Hindi natutugunan ng kahilingang ito ang mga kinakailangan para sa Barangay Clearance. Makipag-ugnayan sa tanggapan ng barangay.",
        ],
    ];
}

function clearance_rejection_message(string $code): ?string {
    $templates = clearance_rejection_templates();
    return $templates[$code]["message"] ?? null;
}
