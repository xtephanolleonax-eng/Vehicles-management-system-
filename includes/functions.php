<?php
// includes/functions.php - small helpers shared by every page

// Escape text before printing it in HTML (stops XSS)
function e($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// Format money: 1500 -> "TSh 1,500"
function tsh($n) {
    return 'TSh ' . number_format((float)$n, 0);
}

// Format minutes: 135 -> "2h 15m"
function duration(int $min): string {
    return intdiv($min, 60) . 'h ' . ($min % 60) . 'm';
}

// ---------- Parking slots and reservations ----------

// SQL conditions for a slots table aliased as "s".
// A slot is FREE when it is not occupied and no customer has an active reservation on it.
const SLOT_HELD_SQL = "EXISTS (SELECT 1 FROM reservations rv WHERE rv.slot_id = s.id AND rv.status = 'active' AND rv.expires_at > NOW())";
const SLOT_FREE_SQL = "(s.status = 'free' AND NOT " . SLOT_HELD_SQL . ")";

// "t  123 abc " -> "T 123 ABC" so the same plate always matches
function normalize_plate(string $p): string {
    return strtoupper(trim(preg_replace('/\s+/', ' ', $p)));
}

// ---------- Company details and areas (public site) ----------

// Company details saved on the Company page, with sample defaults
function get_settings(PDO $pdo): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [
        'company_name' => 'City Parking',
        'tagline'      => 'Safe, easy parking in the heart of town. Pick your slot before you arrive.',
        'phone'        => '+255 700 000 000',
        'whatsapp'     => '255700000000',
        'email'        => 'info@cityparking.example',
        'address'      => 'Main Road, Singida, Tanzania',
        'hours'        => 'Open every day, 24 hours',
    ];
    try {
        foreach ($pdo->query('SELECT name, value FROM settings') as $r) {
            $cache[$r['name']] = $r['value'];
        }
    } catch (PDOException $e) { /* settings table not created yet */ }
    return $cache;
}

// tel: link from a phone number: "+255 700 000 000" -> "tel:+255700000000"
function phone_link(string $p): string {
    return 'tel:' . preg_replace('/[^0-9+]/', '', $p);
}

// Google Maps link for an area (uses the saved link, or searches by name and address)
function map_link(array $area): string {
    if (!empty($area['map_url'])) return $area['map_url'];
    return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(($area['name'] ?? $area['area_name'] ?? '') . ' ' . ($area['address'] ?? ''));
}

const VEHICLE_INFO = [
    'car'   => ['label' => 'Cars',        'icon' => "\u{1F697}", 'text' => 'Saloons, SUVs and pickups'],
    'bike'  => ['label' => 'Motorbikes',  'icon' => "\u{1F3CD}\u{FE0F}", 'text' => 'Bodaboda, scooters and bicycles'],
    'truck' => ['label' => 'Trucks',      'icon' => "\u{1F69A}", 'text' => 'Lorries and large vehicles'],
];
