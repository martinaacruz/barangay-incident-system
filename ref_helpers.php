<?php
// Reference numbers: YEAR-NUMBER, e.g. 2026-0001. The number starts again at 0001 every new year
// (2027-0001, 2027-0002, ...). Nothing extra is saved in the database: the number is worked out
// from the order of the reports inside each year, so old reports get a number too.
//
// This file has NO session_start(), so any page can include it (login.php too).

function ref_map($conn) {
    static $map = null;                    // loaded once per page load
    if ($map === null) {
        $map = [];
        $count = [];
        $result = $conn->query("SELECT incident_id, YEAR(created_at) AS y FROM incidents ORDER BY incident_id");
        while ($row = $result->fetch_assoc()) {
            $y = $row['y'];
            $count[$y] = ($count[$y] ?? 0) + 1;
            $map[(int)$row['incident_id']] = $y . "-" . str_pad($count[$y], 4, "0", STR_PAD_LEFT);
        }
    }
    return $map;
}

// 2026-0001
function ref_code($conn, $incident_id) {
    $map = ref_map($conn);
    return $map[(int)$incident_id] ?? (date("Y") . "-" . str_pad((int)$incident_id, 4, "0", STR_PAD_LEFT));
}

// for the search box: "2026-0001" or "REF-2026-0001" gives the incident id,
// plain digits are treated as an incident id (old behaviour), anything else gives null
function ref_lookup($conn, $text) {
    $text = trim($text);
    if (preg_match('/^(?:ref-?)?(\d{4})-(\d+)$/i', $text, $m)) {
        $want = $m[1] . "-" . str_pad((int)$m[2], 4, "0", STR_PAD_LEFT);
        $id = array_search($want, ref_map($conn), true);
        return $id === false ? 0 : (int)$id;          // 0 = no report has that number
    }
    if (preg_match('/^(?:ref-?)?\d+$/i', $text)) {
        return intval(preg_replace('/\D/', '', $text));
    }
    return null;
}