<?php
/**
 * UniGuard Automated AI Security Report Engine
 * 100% Pure Vanilla PHP + PDO (Zero Frameworks, Zero External SDKs).
 *
 * Aggregates real operational security data from MySQL for Monthly and Annual
 * periods (campus-wide for CSO or sector-scoped for OIC), computes trend deltas,
 * posture score, and hotspot analytics, and generates AI executive narratives
 * via either:
 *   1. Direct pure-PHP cURL call to Gemini REST API (if API key is configured), OR
 *   2. Built-in pure-PHP Statistical & Natural Language Generation (NLG) AI Engine.
 */
class AiReportEngine {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    /**
     * Generate a complete automated AI security report for a given period and scope.
     *
     * @param string      $frequency 'Monthly' or 'Annually'
     * @param int         $year      4-digit year (e.g. 2026)
     * @param int|null    $month     1..12 (required for Monthly)
     * @param string      $scope     'campus' or 'sector'
     * @param string|null $sector    Sector name when $scope === 'sector'
     * @return array
     */
    public function generate($frequency, $year, $month = null, $scope = 'campus', $sector = null) {
        $frequency = (strcasecmp($frequency, 'Annually') === 0 || strcasecmp($frequency, 'Annual') === 0)
            ? 'Annually'
            : 'Monthly';

        $year = max(2020, min(2100, intval($year ?: date('Y'))));
        if ($frequency === 'Monthly') {
            $month = max(1, min(12, intval($month ?: date('n'))));
            $startTs = sprintf('%04d-%02d-01 00:00:00', $year, $month);
            $lastDay = date('t', strtotime($startTs));
            $endTs   = sprintf('%04d-%02d-%02d 23:59:59', $year, $month, $lastDay);
            $periodKey   = sprintf('%04d-%02d', $year, $month);
            $periodLabel = date('F Y', strtotime($startTs));

            // Previous month for trend comparison
            $prevTime    = strtotime('-1 month', strtotime($startTs));
            $prevStartTs = date('Y-m-01 00:00:00', $prevTime);
            $prevEndTs   = date('Y-m-t 23:59:59', $prevTime);
            $prevLabel   = date('F Y', $prevTime);
        } else {
            $month       = null;
            $startTs     = sprintf('%04d-01-01 00:00:00', $year);
            $endTs       = sprintf('%04d-12-31 23:59:59', $year);
            $periodKey   = sprintf('%04d', $year);
            $periodLabel = "Year {$year}";

            // Previous year for trend comparison
            $prevYear    = $year - 1;
            $prevStartTs = sprintf('%04d-01-01 00:00:00', $prevYear);
            $prevEndTs   = sprintf('%04d-12-31 23:59:59', $prevYear);
            $prevLabel   = "Year {$prevYear}";
        }

        $sector = trim((string)$sector);
        if ($scope !== 'sector' || $sector === '' || strcasecmp($sector, 'All') === 0 || strcasecmp($sector, 'All Campus Sectors') === 0) {
            $scope  = 'campus';
            $sector = '';
        }

        $current  = $this->collectMetrics($startTs, $endTs, $sector);
        $previous = $this->collectMetrics($prevStartTs, $prevEndTs, $sector);
        $timeline = $this->collectTimeline($frequency, $year, $month, $startTs, $endTs, $sector);
        $trends   = $this->computeTrends($current, $previous, $prevLabel);
        $posture  = $this->computeSecurityPosture($current);

        $context = [
            'frequency'    => $frequency,
            'year'         => $year,
            'month'        => $month,
            'period_key'   => $periodKey,
            'period_label' => $periodLabel,
            'scope'        => $scope,
            'sector'       => $scope === 'sector' ? $sector : 'All Campus Sectors',
            'start_date'   => substr($startTs, 0, 10),
            'end_date'     => substr($endTs, 0, 10),
            'generated_at' => date('Y-m-d H:i:s'),
        ];

        // Attempt optional external Gemini REST call (pure PHP cURL, zero frameworks);
        // seamlessly fall back to built-in pure-PHP AI Analyst Engine.
        $aiAnalysis = $this->generateExternalAiNarrative($context, $current, $trends, $posture);
        $aiEngine   = 'Gemini AI (Direct REST)';
        if ($aiAnalysis === null) {
            $aiAnalysis = $this->generateBuiltInAiNarrative($context, $current, $trends, $posture);
            $aiEngine   = 'UniGuard Built-in AI Analyst';
        }

        $scopeTag = $scope === 'sector'
            ? 'SEC-' . strtoupper(substr(md5(strtolower($sector)), 0, 6))
            : 'CAMPUS';
        $freqTag  = $frequency === 'Annually' ? 'A' : 'M';
        $code     = "AUTO-{$scopeTag}-{$freqTag}-{$periodKey}";

        $freqLabel = $frequency === 'Annually' ? 'Annual' : 'Monthly';
        $title = $scope === 'sector'
            ? "{$sector} — {$freqLabel} AI Security Report ({$periodLabel})"
            : "University-Wide {$freqLabel} AI Security Report ({$periodLabel})";

        return [
            'code'        => $code,
            'title'       => $title,
            'meta'        => $context,
            'ai_engine'   => $aiEngine,
            'posture'     => $posture,
            'metrics'     => $current,
            'trends'      => $trends,
            'timeline'    => $timeline,
            'ai_analysis' => $aiAnalysis,
        ];
    }

    /**
     * Discover available years, months, and sectors from live MySQL tables.
     */
    public function getAvailableOptions($sector = '') {
        $monthsMap = [];
        $yearsMap  = [];

        // Always include current year and current month
        $curYear  = intval(date('Y'));
        $curMonth = date('Y-m');
        $yearsMap[$curYear]   = true;
        $monthsMap[$curMonth] = true;

        $dateQueries = [
            "SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') AS ym FROM incidents WHERE created_at IS NOT NULL",
            "SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') AS ym FROM gate_logs WHERE created_at IS NOT NULL",
            "SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') AS ym FROM visitor_requests WHERE created_at IS NOT NULL",
            "SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') AS ym FROM events WHERE created_at IS NOT NULL",
            "SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') AS ym FROM tasks WHERE created_at IS NOT NULL",
            "SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') AS ym FROM vehicle_passes WHERE created_at IS NOT NULL",
            "SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') AS ym FROM lost_found_items WHERE created_at IS NOT NULL",
        ];

        foreach ($dateQueries as $sql) {
            try {
                $rows = $this->db->query($sql)->fetchAll(PDO::FETCH_COLUMN);
                foreach ($rows as $ym) {
                    if ($ym && preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) {
                        $monthsMap[$ym] = true;
                        $yearsMap[intval($m[1])] = true;
                    }
                }
            } catch (Exception $e) {
                // Skip if a table is absent in a partial DB setup
            }
        }

        $months = array_keys($monthsMap);
        rsort($months);
        $monthObjects = [];
        foreach ($months as $ym) {
            list($y, $m) = explode('-', $ym);
            $monthObjects[] = [
                'value' => $ym,
                'year'  => intval($y),
                'month' => intval($m),
                'label' => date('F Y', strtotime("{$ym}-01")),
            ];
        }

        $years = array_keys($yearsMap);
        rsort($years);

        $sectors = [];
        try {
            $rows = $this->db->query(
                "SELECT DISTINCT assigned_sector FROM oics WHERE assigned_sector IS NOT NULL AND assigned_sector != '' ORDER BY assigned_sector ASC"
            )->fetchAll(PDO::FETCH_COLUMN);
            $sectors = array_values(array_unique(array_filter(array_map('trim', $rows))));
        } catch (Exception $e) {
            $sectors = [];
        }

        return [
            'months'  => $monthObjects,
            'years'   => $years,
            'sectors' => $sectors,
        ];
    }

    /**
     * Extract short keywords from a sector name so gate_logs / locations match cleanly.
     */
    private function getSectorKeyword($sector) {
        $s = strtolower(trim($sector));
        if (strpos($s, 'main gate') !== false) return 'Main';
        if (strpos($s, 'ucsc') !== false) return 'UCSC';
        if (strpos($s, 'science') !== false) return 'Science';
        if (strpos($s, 'arts') !== false) return 'Arts';
        if (strpos($s, 'law') !== false || strpos($s, 'education') !== false) return 'Law';
        if (strpos($s, 'management') !== false) return 'Management';
        if (strpos($s, 'medical') !== false || strpos($s, 'medicine') !== false || strpos($s, 'kynsey') !== false) return 'Medical';
        if (strpos($s, 'college house') !== false || strpos($s, 'administration') !== false) return 'College House';
        if (strpos($s, 'library') !== false) return 'Library';
        if (strpos($s, 'technology') !== false || strpos($s, 'nursing') !== false) return 'Technology';
        if (strpos($s, 'grounds') !== false || strpos($s, 'gymnasium') !== false || strpos($s, 'king george') !== false) return 'Grounds';
        if (strpos($s, 'hostel') !== false) return 'Hostel';
        $parts = preg_split('/[\s&\-]+/', trim($sector));
        return $parts[0] ?? $sector;
    }

    /**
     * Collect real operational security metrics across all 7 MySQL tables for [$startTs, $endTs].
     */
    private function collectMetrics($startTs, $endTs, $sector = '') {
        $hasSector = ($sector !== '');
        $secLike   = $hasSector ? '%' . $sector . '%' : '';
        $secKey    = $hasSector ? '%' . $this->getSectorKeyword($sector) . '%' : '';

        // 1. INCIDENTS
        $incidents = [
            'total'           => 0,
            'critical'        => 0,
            'escalated'       => 0,
            'resolved'        => 0,
            'pending'         => 0,
            'resolution_rate' => 100,
            'by_category'     => [],
            'by_sector'       => [],
            'recent'          => [],
        ];
        try {
            $where  = "WHERE created_at BETWEEN :s AND :e";
            $params = [':s' => $startTs, ':e' => $endTs];
            if ($hasSector) {
                $where .= " AND (sector LIKE :sec OR assigned_oic LIKE :sec OR sector LIKE :seck)";
                $params[':sec']  = $secLike;
                $params[':seck'] = $secKey;
            }
            $stmt = $this->db->prepare("
                SELECT id, code, type, category, sector, location, severity, status, escalated_to_cso, created_at
                FROM incidents {$where}
                ORDER BY created_at DESC
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $incidents['total'] = count($rows);
            $catCounts = [];
            $secCounts = [];
            foreach ($rows as $r) {
                $sev = strtolower((string)($r['severity'] ?? ''));
                $st  = strtolower((string)($r['status'] ?? ''));
                if (in_array($sev, ['critical', 'high'], true)) {
                    $incidents['critical']++;
                }
                if (!empty($r['escalated_to_cso']) && intval($r['escalated_to_cso']) === 1) {
                    $incidents['escalated']++;
                }
                if (in_array($st, ['resolved', 'closed', 'completed'], true)) {
                    $incidents['resolved']++;
                } else {
                    $incidents['pending']++;
                }
                $cat = trim((string)($r['category'] ?: $r['type'] ?: 'General'));
                $sec = trim((string)($r['sector'] ?: 'Campus Wide'));
                $catCounts[$cat] = ($catCounts[$cat] ?? 0) + 1;
                $secCounts[$sec] = ($secCounts[$sec] ?? 0) + 1;
            }
            arsort($catCounts);
            arsort($secCounts);
            $incidents['by_category'] = $this->assocToBreakdown($catCounts, 6);
            $incidents['by_sector']   = $this->assocToBreakdown($secCounts, 6);
            $incidents['resolution_rate'] = $incidents['total'] > 0
                ? round(($incidents['resolved'] / $incidents['total']) * 100, 1)
                : 100.0;
            $incidents['recent'] = array_slice(array_map(function ($r) {
                return [
                    'code'     => $r['code'],
                    'type'     => $r['type'] ?: $r['category'],
                    'sector'   => $r['sector'],
                    'severity' => $r['severity'],
                    'status'   => $r['status'],
                    'date'     => substr((string)$r['created_at'], 0, 10),
                ];
            }, $rows), 0, 5);
        } catch (Exception $e) {
        }

        // 2. GATE LOGS (Vehicle, Student, Staff, Visitor Movements)
        $gateLogs = [
            'total'        => 0,
            'entries'      => 0,
            'exits'        => 0,
            'authorized'   => 0,
            'denied'       => 0,
            'by_type'      => [],
            'by_gate'      => [],
            'peak_hour'    => null,
            'peak_count'   => 0,
        ];
        try {
            $where  = "WHERE g.created_at BETWEEN :s AND :e";
            $params = [':s' => $startTs, ':e' => $endTs];
            if ($hasSector) {
                $where .= " AND (g.gate_name LIKE :seck OR g.jso_id IN (SELECT id FROM jsos WHERE assigned_sector LIKE :sec))";
                $params[':sec']  = $secLike;
                $params[':seck'] = $secKey;
            }
            $stmt = $this->db->prepare("
                SELECT g.gate_name, g.verification_type, g.movement_type, g.status, HOUR(g.created_at) AS hr
                FROM gate_logs g {$where}
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $gateLogs['total'] = count($rows);
            $typeCounts = [];
            $gateCounts = [];
            $hourCounts = [];
            foreach ($rows as $r) {
                $mv = strtoupper(trim((string)($r['movement_type'] ?? '')));
                $st = strtolower(trim((string)($r['status'] ?? '')));
                if ($mv === 'ENTRY' || $mv === 'IN') {
                    $gateLogs['entries']++;
                } elseif ($mv === 'EXIT' || $mv === 'OUT') {
                    $gateLogs['exits']++;
                }
                if (strpos($st, 'denied') !== false || strpos($st, 'reject') !== false || strpos($st, 'unauth') !== false) {
                    $gateLogs['denied']++;
                } else {
                    $gateLogs['authorized']++;
                }

                $vt = ucfirst(strtolower(trim((string)($r['verification_type'] ?: 'Other'))));
                $gn = trim((string)($r['gate_name'] ?: 'Unassigned Gate'));
                $typeCounts[$vt] = ($typeCounts[$vt] ?? 0) + 1;
                $gateCounts[$gn] = ($gateCounts[$gn] ?? 0) + 1;
                if ($r['hr'] !== null) {
                    $h = intval($r['hr']);
                    $hourCounts[$h] = ($hourCounts[$h] ?? 0) + 1;
                }
            }
            arsort($typeCounts);
            arsort($gateCounts);
            $gateLogs['by_type'] = $this->assocToBreakdown($typeCounts, 5);
            $gateLogs['by_gate'] = $this->assocToBreakdown($gateCounts, 5);
            if (!empty($hourCounts)) {
                arsort($hourCounts);
                $peakH = array_key_first($hourCounts);
                $gateLogs['peak_count'] = $hourCounts[$peakH];
                $nextH = ($peakH + 1) % 24;
                $gateLogs['peak_hour'] = sprintf('%02d:00 - %02d:00', $peakH, $nextH);
            }
        } catch (Exception $e) {
        }

        // 3. VISITOR REQUESTS
        $visitors = [
            'total'         => 0,
            'passes_issued' => 0,
            'pending'       => 0,
            'rejected'      => 0,
            'by_department' => [],
        ];
        try {
            $where  = "WHERE created_at BETWEEN :s AND :e";
            $params = [':s' => $startTs, ':e' => $endTs];
            if ($hasSector) {
                $where .= " AND (assigned_oic LIKE :sec OR department LIKE :seck)";
                $params[':sec']  = $secLike;
                $params[':seck'] = $secKey;
            }
            $stmt = $this->db->prepare("SELECT status, department FROM visitor_requests {$where}");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $visitors['total'] = count($rows);
            $deptCounts = [];
            foreach ($rows as $r) {
                $st = strtolower((string)($r['status'] ?? ''));
                if (strpos($st, 'issued') !== false || strpos($st, 'approved') !== false) {
                    $visitors['passes_issued']++;
                } elseif (strpos($st, 'reject') !== false || strpos($st, 'denied') !== false) {
                    $visitors['rejected']++;
                } else {
                    $visitors['pending']++;
                }
                $d = trim((string)($r['department'] ?: 'General Administration'));
                $deptCounts[$d] = ($deptCounts[$d] ?? 0) + 1;
            }
            arsort($deptCounts);
            $visitors['by_department'] = $this->assocToBreakdown($deptCounts, 5);
        } catch (Exception $e) {
        }

        // 4. VEHICLE & NIGHT PASSES
        $vehiclePasses = [
            'total'    => 0,
            'standard' => 0,
            'night'    => 0,
            'approved' => 0,
            'pending'  => 0,
            'rejected' => 0,
        ];
        try {
            $where  = "WHERE created_at BETWEEN :s AND :e";
            $params = [':s' => $startTs, ':e' => $endTs];
            if ($hasSector) {
                $where .= " AND (sector LIKE :sec OR sector LIKE :seck OR sector IS NULL OR sector = '')";
                $params[':sec']  = $secLike;
                $params[':seck'] = $secKey;
            }
            $stmt = $this->db->prepare("SELECT pass_type, status FROM vehicle_passes {$where}");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $vehiclePasses['total'] = count($rows);
            foreach ($rows as $r) {
                $pt = strtolower((string)($r['pass_type'] ?? 'standard'));
                $st = strtolower((string)($r['status'] ?? ''));
                if (strpos($pt, 'night') !== false) {
                    $vehiclePasses['night']++;
                } else {
                    $vehiclePasses['standard']++;
                }
                if (strpos($st, 'approv') !== false || strpos($st, 'active') !== false) {
                    $vehiclePasses['approved']++;
                } elseif (strpos($st, 'reject') !== false || strpos($st, 'revok') !== false) {
                    $vehiclePasses['rejected']++;
                } else {
                    $vehiclePasses['pending']++;
                }
            }
        } catch (Exception $e) {
        }

        // 5. CAMPUS EVENTS
        $events = [
            'total'             => 0,
            'total_attendees'   => 0,
            'officers_deployed' => 0,
            'pending'           => 0,
        ];
        try {
            $where  = "WHERE (created_at BETWEEN :s AND :e OR (event_date IS NOT NULL AND CONCAT(event_date, ' 00:00:00') BETWEEN :s2 AND :e2))";
            $params = [':s' => $startTs, ':e' => $endTs, ':s2' => $startTs, ':e2' => $endTs];
            if ($hasSector) {
                $where .= " AND (assigned_oic LIKE :sec OR venue LIKE :seck)";
                $params[':sec']  = $secLike;
                $params[':seck'] = $secKey;
            }
            $stmt = $this->db->prepare("SELECT status, expected_attendees FROM events {$where}");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $events['total'] = count($rows);
            foreach ($rows as $r) {
                $events['total_attendees'] += intval($r['expected_attendees'] ?? 0);
                $st = strtolower((string)($r['status'] ?? ''));
                if (strpos($st, 'deploy') !== false || strpos($st, 'complet') !== false || strpos($st, 'approv') !== false) {
                    $events['officers_deployed']++;
                } else {
                    $events['pending']++;
                }
            }
        } catch (Exception $e) {
        }

        // 6. SHIFT TASKS
        $tasks = [
            'total'           => 0,
            'completed'       => 0,
            'in_progress'     => 0,
            'pending'         => 0,
            'high_priority'   => 0,
            'completion_rate' => 100,
        ];
        try {
            $where  = "WHERE created_at BETWEEN :s AND :e";
            $params = [':s' => $startTs, ':e' => $endTs];
            if ($hasSector) {
                $where .= " AND (sector LIKE :sec OR sector LIKE :seck)";
                $params[':sec']  = $secLike;
                $params[':seck'] = $secKey;
            }
            $stmt = $this->db->prepare("SELECT status, priority FROM tasks {$where}");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $tasks['total'] = count($rows);
            foreach ($rows as $r) {
                $st = strtolower((string)($r['status'] ?? ''));
                $pr = strtolower((string)($r['priority'] ?? ''));
                if ($st === 'completed' || $st === 'done') {
                    $tasks['completed']++;
                } elseif (strpos($st, 'progress') !== false) {
                    $tasks['in_progress']++;
                } else {
                    $tasks['pending']++;
                }
                if ($pr === 'high' || $pr === 'critical' || $pr === 'urgent') {
                    $tasks['high_priority']++;
                }
            }
            $tasks['completion_rate'] = $tasks['total'] > 0
                ? round(($tasks['completed'] / $tasks['total']) * 100, 1)
                : 100.0;
        } catch (Exception $e) {
        }

        // 7. LOST & FOUND OPERATIONS
        $lostFound = [
            'total'         => 0,
            'found_items'   => 0,
            'lost_reports'  => 0,
            'returned'      => 0,
            'active'        => 0,
            'recovery_rate' => 0,
        ];
        try {
            $where  = "WHERE created_at BETWEEN :s AND :e";
            $params = [':s' => $startTs, ':e' => $endTs];
            if ($hasSector) {
                $where .= " AND (location LIKE :seck OR reported_by_id IN (SELECT id FROM jsos WHERE assigned_sector LIKE :sec))";
                $params[':sec']  = $secLike;
                $params[':seck'] = $secKey;
            }
            $stmt = $this->db->prepare("SELECT type, status FROM lost_found_items {$where}");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $lostFound['total'] = count($rows);
            foreach ($rows as $r) {
                $tp = strtolower((string)($r['type'] ?? ''));
                $st = strtolower((string)($r['status'] ?? ''));
                if ($tp === 'found') {
                    $lostFound['found_items']++;
                } else {
                    $lostFound['lost_reports']++;
                }
                if (in_array($st, ['returned', 'claimed', 'resolved'], true)) {
                    $lostFound['returned']++;
                } else {
                    $lostFound['active']++;
                }
            }
            $lostFound['recovery_rate'] = $lostFound['total'] > 0
                ? round(($lostFound['returned'] / $lostFound['total']) * 100, 1)
                : 0.0;
        } catch (Exception $e) {
        }

        // 8. ACTIVE WORKFORCE SNAPSHOT
        $workforce = ['active_oics' => 0, 'active_jsos' => 0];
        try {
            if ($hasSector) {
                $s1 = $this->db->prepare("SELECT COUNT(*) FROM oics WHERE status = 'Active' AND assigned_sector LIKE :sec");
                $s1->execute([':sec' => $secLike]);
                $workforce['active_oics'] = intval($s1->fetchColumn());

                $s2 = $this->db->prepare("SELECT COUNT(*) FROM jsos WHERE status = 'Active' AND assigned_sector LIKE :sec");
                $s2->execute([':sec' => $secLike]);
                $workforce['active_jsos'] = intval($s2->fetchColumn());
            } else {
                $workforce['active_oics'] = intval($this->db->query("SELECT COUNT(*) FROM oics WHERE status = 'Active'")->fetchColumn());
                $workforce['active_jsos'] = intval($this->db->query("SELECT COUNT(*) FROM jsos WHERE status = 'Active'")->fetchColumn());
            }
        } catch (Exception $e) {
        }

        return [
            'incidents'      => $incidents,
            'gate_logs'      => $gateLogs,
            'visitors'       => $visitors,
            'vehicle_passes' => $vehiclePasses,
            'events'         => $events,
            'tasks'          => $tasks,
            'lost_found'     => $lostFound,
            'workforce'      => $workforce,
        ];
    }

    /**
     * Build pure-data activity timeline (12 months for Annual, 4-5 weeks for Monthly).
     */
    private function collectTimeline($frequency, $year, $month, $startTs, $endTs, $sector = '') {
        $hasSector = ($sector !== '');
        $secLike   = $hasSector ? '%' . $sector . '%' : '';
        $secKey    = $hasSector ? '%' . $this->getSectorKeyword($sector) . '%' : '';

        $buckets = [];
        if ($frequency === 'Annually') {
            $monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
            for ($m = 1; $m <= 12; $m++) {
                $buckets[$m] = ['label' => $monthNames[$m - 1], 'gate_logs' => 0, 'incidents' => 0, 'total' => 0];
            }
            try {
                $sql = "SELECT MONTH(g.created_at) AS b, COUNT(*) AS c FROM gate_logs g WHERE g.created_at BETWEEN :s AND :e";
                $p   = [':s' => $startTs, ':e' => $endTs];
                if ($hasSector) {
                    $sql .= " AND (g.gate_name LIKE :seck OR g.jso_id IN (SELECT id FROM jsos WHERE assigned_sector LIKE :sec))";
                    $p[':sec'] = $secLike;
                    $p[':seck'] = $secKey;
                }
                $sql .= " GROUP BY MONTH(g.created_at)";
                $st = $this->db->prepare($sql);
                $st->execute($p);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $b = intval($r['b']);
                    if (isset($buckets[$b])) $buckets[$b]['gate_logs'] = intval($r['c']);
                }
            } catch (Exception $e) {}

            try {
                $sql = "SELECT MONTH(created_at) AS b, COUNT(*) AS c FROM incidents WHERE created_at BETWEEN :s AND :e";
                $p   = [':s' => $startTs, ':e' => $endTs];
                if ($hasSector) {
                    $sql .= " AND (sector LIKE :sec OR assigned_oic LIKE :sec OR sector LIKE :seck)";
                    $p[':sec'] = $secLike;
                    $p[':seck'] = $secKey;
                }
                $sql .= " GROUP BY MONTH(created_at)";
                $st = $this->db->prepare($sql);
                $st->execute($p);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $b = intval($r['b']);
                    if (isset($buckets[$b])) $buckets[$b]['incidents'] = intval($r['c']);
                }
            } catch (Exception $e) {}
        } else {
            for ($w = 1; $w <= 5; $w++) {
                $buckets[$w] = ['label' => "Week {$w}", 'gate_logs' => 0, 'incidents' => 0, 'total' => 0];
            }
            try {
                $sql = "SELECT LEAST(5, FLOOR((DAY(g.created_at) - 1) / 7) + 1) AS b, COUNT(*) AS c FROM gate_logs g WHERE g.created_at BETWEEN :s AND :e";
                $p   = [':s' => $startTs, ':e' => $endTs];
                if ($hasSector) {
                    $sql .= " AND (g.gate_name LIKE :seck OR g.jso_id IN (SELECT id FROM jsos WHERE assigned_sector LIKE :sec))";
                    $p[':sec'] = $secLike;
                    $p[':seck'] = $secKey;
                }
                $sql .= " GROUP BY b";
                $st = $this->db->prepare($sql);
                $st->execute($p);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $b = intval($r['b']);
                    if (isset($buckets[$b])) $buckets[$b]['gate_logs'] = intval($r['c']);
                }
            } catch (Exception $e) {}

            try {
                $sql = "SELECT LEAST(5, FLOOR((DAY(created_at) - 1) / 7) + 1) AS b, COUNT(*) AS c FROM incidents WHERE created_at BETWEEN :s AND :e";
                $p   = [':s' => $startTs, ':e' => $endTs];
                if ($hasSector) {
                    $sql .= " AND (sector LIKE :sec OR assigned_oic LIKE :sec OR sector LIKE :seck)";
                    $p[':sec'] = $secLike;
                    $p[':seck'] = $secKey;
                }
                $sql .= " GROUP BY b";
                $st = $this->db->prepare($sql);
                $st->execute($p);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $b = intval($r['b']);
                    if (isset($buckets[$b])) $buckets[$b]['incidents'] = intval($r['c']);
                }
            } catch (Exception $e) {}
        }

        foreach ($buckets as $k => $b) {
            $buckets[$k]['total'] = $b['gate_logs'] + $b['incidents'];
        }
        return array_values($buckets);
    }

    /**
     * Compute period-over-period deltas against previous month or previous year.
     */
    private function computeTrends($cur, $prev, $prevLabel) {
        $calc = function ($now, $before) {
            $delta = $now - $before;
            $pct   = null;
            if ($before > 0) {
                $pct = round(($delta / $before) * 100, 1);
            } elseif ($now > 0) {
                $pct = 100.0;
            } else {
                $pct = 0.0;
            }
            return [
                'current'   => $now,
                'previous'  => $before,
                'delta'     => $delta,
                'pct'       => $pct,
                'direction' => $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat'),
            ];
        };

        return [
            'compared_to' => $prevLabel,
            'incidents'   => $calc($cur['incidents']['total'], $prev['incidents']['total']),
            'gate_logs'   => $calc($cur['gate_logs']['total'], $prev['gate_logs']['total']),
            'visitors'    => $calc($cur['visitors']['total'], $prev['visitors']['total']),
            'tasks'       => $calc($cur['tasks']['total'], $prev['tasks']['total']),
            'lost_found'  => $calc($cur['lost_found']['total'], $prev['lost_found']['total']),
        ];
    }

    /**
     * Compute quantitative Security Posture Score (0-100) and Risk Rating from live indicators.
     */
    private function computeSecurityPosture($m) {
        $score = 100;

        // Deductions based on real unresolved risks
        $score -= min(30, $m['incidents']['critical'] * 12);
        $score -= min(20, $m['incidents']['pending'] * 7);
        $score -= min(15, $m['incidents']['escalated'] * 6);
        $score -= min(15, $m['gate_logs']['denied'] * 4);

        if ($m['tasks']['total'] > 0 && $m['tasks']['completion_rate'] < 100) {
            $gap = 100 - $m['tasks']['completion_rate'];
            $score -= min(15, round($gap * 0.25));
        }

        if ($m['vehicle_passes']['pending'] > 0) {
            $score -= min(6, $m['vehicle_passes']['pending'] * 2);
        }

        $score = max(15, min(100, intval(round($score))));

        if ($score >= 85) {
            $riskLevel = 'Low';
            $status    = 'Optimal Security Posture';
        } elseif ($score >= 70) {
            $riskLevel = 'Moderate';
            $status    = 'Stable — Minor Follow-Ups';
        } elseif ($score >= 50) {
            $riskLevel = 'Elevated';
            $status    = 'Elevated Vigilance Required';
        } else {
            $riskLevel = 'High';
            $status    = 'High Risk — Immediate Action';
        }

        return [
            'score'      => $score,
            'risk_level' => $riskLevel,
            'status'     => $status,
        ];
    }

    /**
     * Optional Mode A: Direct Pure-PHP cURL call to Gemini REST API (no SDK/framework).
     * Returns null if no API key is configured or if request fails, triggering automatic fallback.
     */
    private function generateExternalAiNarrative($ctx, $metrics, $trends, $posture) {
        $apiKey = getenv('GEMINI_API_KEY') ?: '';
        if ($apiKey === '') {
            try {
                $st = $this->db->prepare("SELECT setting_value FROM system_settings WHERE setting_key IN ('gemini_api_key', 'ai_api_key') AND setting_value != '' LIMIT 1");
                $st->execute();
                $val = $st->fetchColumn();
                if ($val) $apiKey = trim((string)$val);
            } catch (Exception $e) {
            }
        }

        if ($apiKey === '' || !function_exists('curl_init')) {
            return null;
        }

        $payloadSummary = json_encode([
            'context' => $ctx,
            'posture' => $posture,
            'metrics' => $metrics,
            'trends'  => $trends,
        ]);

        $prompt = "You are a university campus security analyst for UniGuard (University of Colombo). "
            . "Analyze ONLY the following real database metrics JSON and return STRICT valid JSON (no markdown fences) with keys: "
            . "\"executive_summary\" (2 concise professional paragraphs separated by \\n\\n citing exact numbers), "
            . "\"risk_assessment\" (1 concise paragraph), "
            . "\"key_findings\" (array of 4-5 objects with keys \"level\" in ['positive','info','warning','critical'], \"title\", \"detail\"), "
            . "\"recommendations\" (array of 3-4 concise, actionable strings).\n\nDATA:\n{$payloadSummary}";

        $url  = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . urlencode($apiKey);
        $body = json_encode([
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature'      => 0.3,
                'responseMimeType' => 'application/json',
            ],
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 12,
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!$resp || $code < 200 || $code >= 300) {
            return null;
        }

        $decoded = json_decode($resp, true);
        $text    = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
        $text    = preg_replace('/^```json\s*|\s*```$/i', '', trim((string)$text));
        $parsed  = json_decode($text, true);

        if (!is_array($parsed) || empty($parsed['executive_summary']) || !is_array($parsed['key_findings'] ?? null)) {
            return null;
        }

        return [
            'executive_summary' => trim((string)$parsed['executive_summary']),
            'risk_assessment'   => trim((string)($parsed['risk_assessment'] ?? '')),
            'key_findings'      => array_slice($parsed['key_findings'], 0, 6),
            'recommendations'   => array_slice(array_values($parsed['recommendations'] ?? []), 0, 5),
        ];
    }

    /**
     * Mode B (Default Built-in AI Analyst — 100% Pure PHP, Zero Frameworks, Offline-Ready):
     * Performs statistical reasoning, anomaly detection, hotspot identification, and
     * Natural Language Generation (NLG) directly from live MySQL operational data.
     */
    private function generateBuiltInAiNarrative($ctx, $m, $trends, $posture) {
        $scopeName = $ctx['scope'] === 'sector' ? "the {$ctx['sector']} sector" : 'all University of Colombo campus sectors';
        $period    = $ctx['period_label'];
        $freqLower = ($ctx['frequency'] === 'Annually') ? 'annual' : 'monthly';
        $prevLabel = $trends['compared_to'];

        $inc  = $m['incidents'];
        $gate = $m['gate_logs'];
        $vis  = $m['visitors'];
        $veh  = $m['vehicle_passes'];
        $ev   = $m['events'];
        $tsk  = $m['tasks'];
        $lf   = $m['lost_found'];
        $wf   = $m['workforce'];

        // --- Paragraph 1: Executive Overview ---
        $totalActivities = $inc['total'] + $gate['total'] + $vis['total'] + $veh['total'] + $ev['total'] + $tsk['total'] + $lf['total'];
        if ($totalActivities === 0) {
            $p1 = "During {$period}, UniGuard's automated monitoring recorded no logged security incidents, gate checkpoint scans, or pass transactions across {$scopeName}. "
                . "With {$wf['active_oics']} active OIC(s) and {$wf['active_jsos']} active JSO(s) on the roster, the baseline security posture score stands at {$posture['score']}/100 ({$posture['risk_level']} Risk).";
            $p2 = "Because operational log volume for {$period} is currently empty, no adverse anomalies or perimeter escalations were detected. "
                . "Select an active reporting period with recorded checkpoint scans or incidents to review deeper trend comparisons and hotspot insights.";
        } else {
            $gatePhrase = $gate['total'] > 0
                ? sprintf(
                    "%d verified gate checkpoint movements (%d entries, %d exits%s)",
                    $gate['total'],
                    $gate['entries'],
                    $gate['exits'],
                    $gate['peak_hour'] ? ", peaking between {$gate['peak_hour']}" : ''
                )
                : "no recorded gate checkpoint logs";

            $incPhrase = $inc['total'] > 0
                ? sprintf(
                    "%d security incident%s (%d resolved, %d pending%s)",
                    $inc['total'],
                    $inc['total'] === 1 ? '' : 's',
                    $inc['resolved'],
                    $inc['pending'],
                    $inc['critical'] > 0 ? ", including {$inc['critical']} high/critical" : ''
                )
                : "zero reported security incidents";

            $p1 = "For {$period}, UniGuard's automated {$freqLower} intelligence review across {$scopeName} analyzed {$gatePhrase} alongside {$incPhrase}. "
                . "Overall security readiness is rated {$posture['score']}/100 ({$posture['risk_level']} Risk — {$posture['status']}), supported by {$wf['active_oics']} active OIC(s) and {$wf['active_jsos']} active JSO(s).";

            // --- Paragraph 2: Operational Activity & Trend Delta ---
            $parts = [];
            if ($vis['total'] > 0) {
                $parts[] = "{$vis['total']} visitor request(s) ({$vis['passes_issued']} passes issued)";
            }
            if ($veh['total'] > 0) {
                $parts[] = "{$veh['total']} vehicle pass application(s) ({$veh['approved']} approved, {$veh['night']} night pass)";
            }
            if ($ev['total'] > 0) {
                $parts[] = "{$ev['total']} campus event(s) covering " . number_format($ev['total_attendees']) . " expected attendees";
            }
            if ($tsk['total'] > 0) {
                $parts[] = "{$tsk['completed']}/{$tsk['total']} assigned patrol/shift tasks completed ({$tsk['completion_rate']}%)";
            }
            if ($lf['total'] > 0) {
                $parts[] = "{$lf['total']} lost & found case(s) with a {$lf['recovery_rate']}% return rate";
            }

            $opsSentence = !empty($parts)
                ? 'Operational workload additionally encompassed ' . implode('; ', $parts) . '.'
                : 'Routine perimeter surveillance proceeded without supplementary event or pass backlogs.';

            $trendNotes = [];
            if ($trends['gate_logs']['previous'] > 0 || $trends['gate_logs']['current'] > 0) {
                $d = $trends['gate_logs']['delta'];
                if ($d > 0) {
                    $trendNotes[] = "gate traffic rose by {$d} log(s) compared to {$prevLabel}";
                } elseif ($d < 0) {
                    $trendNotes[] = "gate traffic declined by " . abs($d) . " log(s) compared to {$prevLabel}";
                } else {
                    $trendNotes[] = "gate traffic remained steady versus {$prevLabel}";
                }
            }
            if ($trends['incidents']['previous'] > 0 || $trends['incidents']['current'] > 0) {
                $di = $trends['incidents']['delta'];
                if ($di > 0) {
                    $trendNotes[] = "incident volume increased by {$di} compared to {$prevLabel}";
                } elseif ($di < 0) {
                    $trendNotes[] = "incident volume dropped by " . abs($di) . " compared to {$prevLabel}";
                } else {
                    $trendNotes[] = "incident count matched {$prevLabel}";
                }
            }
            $trendSentence = !empty($trendNotes)
                ? ' Period-over-period analysis indicates that ' . implode(' while ', $trendNotes) . '.'
                : '';

            $p2 = $opsSentence . $trendSentence;
        }

        // --- Key Findings ---
        $findings = [];

        if ($inc['total'] === 0) {
            $findings[] = [
                'level'  => 'positive',
                'title'  => 'Zero Security Incidents Recorded',
                'detail' => "No security incidents were logged across {$scopeName} during {$period}, reflecting strong perimeter deterrence.",
            ];
        } else {
            $topSec = $inc['by_sector'][0]['label'] ?? 'Campus';
            $topCat = $inc['by_category'][0]['label'] ?? 'General';
            $findings[] = [
                'level'  => ($inc['pending'] > 0 || $inc['critical'] > 0) ? 'warning' : 'positive',
                'title'  => $inc['pending'] > 0 ? "{$inc['pending']} Open Incident(s) Pending Closure" : "100% Incident Resolution Achieved",
                'detail' => "{$inc['resolved']} of {$inc['total']} incident(s) ({$inc['resolution_rate']}%) are resolved. Primary category: {$topCat}; highest activity sector: {$topSec}.",
            ];
        }

        if ($gate['total'] > 0) {
            $topGate   = $gate['by_gate'][0]['label'] ?? 'Primary Gate';
            $topGateCt = $gate['by_gate'][0]['count'] ?? 0;
            $topType   = $gate['by_type'][0]['label'] ?? 'General';
            $peakInfo  = $gate['peak_hour'] ? " Peak throughput occurred between {$gate['peak_hour']} ({$gate['peak_count']} logs)." : '';
            $findings[] = [
                'level'  => $gate['denied'] > 0 ? 'warning' : 'info',
                'title'  => "Busiest Checkpoint: {$topGate}",
                'detail' => "{$topGate} accounted for {$topGateCt} of {$gate['total']} total scans. Predominant movement category: {$topType}.{$peakInfo}",
            ];
        }

        if ($tsk['total'] > 0) {
            $findings[] = [
                'level'  => $tsk['completion_rate'] >= 80 ? 'positive' : 'warning',
                'title'  => "Shift Duty Completion at {$tsk['completion_rate']}%",
                'detail' => "{$tsk['completed']} of {$tsk['total']} assigned operational tasks were completed ({$tsk['high_priority']} high-priority).",
            ];
        }

        if ($lf['total'] > 0) {
            $findings[] = [
                'level'  => $lf['recovery_rate'] >= 50 ? 'positive' : 'info',
                'title'  => "Lost & Found Recovery Rate: {$lf['recovery_rate']}%",
                'detail' => "{$lf['returned']} of {$lf['total']} cases ({$lf['found_items']} found items, {$lf['lost_reports']} lost reports) have been returned to owners; {$lf['active']} remain active at Marshal Office.",
            ];
        }

        if ($ev['total'] > 0) {
            $findings[] = [
                'level'  => $ev['pending'] > 0 ? 'warning' : 'positive',
                'title'  => "{$ev['total']} Campus Event(s) Monitored",
                'detail' => "Total expected attendance of " . number_format($ev['total_attendees']) . " participants; officers deployed for {$ev['officers_deployed']} event(s).",
            ];
        }

        if ($vis['total'] > 0 || $veh['total'] > 0) {
            $findings[] = [
                'level'  => ($vis['pending'] + $veh['pending']) > 0 ? 'info' : 'positive',
                'title'  => 'Access Pass & Visitor Screening',
                'detail' => "{$vis['passes_issued']}/{$vis['total']} visitor passes issued and {$veh['approved']}/{$veh['total']} vehicle passes approved ({$veh['pending']} pending review).",
            ];
        }

        // --- Risk Assessment ---
        $riskDrivers = [];
        if ($inc['critical'] > 0) $riskDrivers[] = "{$inc['critical']} critical/high-severity incident(s)";
        if ($inc['pending'] > 0)  $riskDrivers[] = "{$inc['pending']} unresolved incident case(s)";
        if ($gate['denied'] > 0)  $riskDrivers[] = "{$gate['denied']} unauthorized/denied gate access attempt(s)";
        if ($veh['pending'] > 0)  $riskDrivers[] = "{$veh['pending']} pending vehicle pass approval(s)";
        if ($ev['pending'] > 0)   $riskDrivers[] = "{$ev['pending']} event(s) awaiting officer deployment";

        if (!empty($riskDrivers)) {
            $riskAssessment = "Current risk classification is {$posture['risk_level']} (Posture Score: {$posture['score']}/100). "
                . "Primary contributing factors detected in live database records: " . implode(', ', $riskDrivers) . ". "
                . "Targeted follow-up by supervising officers will restore or maintain optimal readiness.";
        } else {
            $riskAssessment = "Current risk classification is {$posture['risk_level']} (Posture Score: {$posture['score']}/100). "
                . "No unresolved critical incidents, denied perimeter breaches, or unstaffed high-risk events were identified during {$period}. "
                . "Standard patrol cadence and barcode checkpoint verification remain effective.";
        }

        // --- Actionable Recommendations ---
        $recs = [];
        if ($inc['pending'] > 0) {
            $topSec = $inc['by_sector'][0]['label'] ?? 'affected sectors';
            $recs[] = "Prioritize closure of the {$inc['pending']} pending security incident(s), with focused OIC review in {$topSec}.";
        }
        if ($gate['total'] > 0 && $gate['peak_hour']) {
            $topGate = $gate['by_gate'][0]['label'] ?? 'primary entrance';
            $recs[] = "Maintain full JSO barcode-scanning coverage at {$topGate} during the peak movement window ({$gate['peak_hour']}).";
        }
        if ($veh['pending'] > 0 || $vis['pending'] > 0) {
            $recs[] = "Clear pending access approvals ({$veh['pending']} vehicle pass, {$vis['pending']} visitor request) before peak campus hours to avoid gate bottlenecks.";
        }
        if ($lf['active'] > 0) {
            $recs[] = "Cross-check {$lf['active']} active Lost & Found item(s) at the Marshal Office against student/staff lost reports to improve recovery turnaround.";
        }
        if ($ev['pending'] > 0) {
            $recs[] = "Finalize JSO deployment rosters for {$ev['pending']} upcoming/pending campus event(s) to guarantee crowd-control readiness.";
        }
        if (count($recs) < 3) {
            $recs[] = "Continue enforcing digital barcode scanning for all registered student/staff vehicles and night passes to sustain audit trail accuracy.";
        }
        if (count($recs) < 3) {
            $recs[] = "Review monthly automated trend deltas at the start of each cycle to proactively balance JSO shift coverage across campus sectors.";
        }

        return [
            'executive_summary' => $p1 . "\n\n" . $p2,
            'risk_assessment'   => $riskAssessment,
            'key_findings'      => array_slice($findings, 0, 6),
            'recommendations'   => array_slice($recs, 0, 4),
        ];
    }

    private function assocToBreakdown($assoc, $limit = 5) {
        $total = array_sum($assoc);
        $out   = [];
        $i     = 0;
        foreach ($assoc as $label => $count) {
            if ($i++ >= $limit) break;
            $out[] = [
                'label' => $label,
                'count' => intval($count),
                'pct'   => $total > 0 ? round(($count / $total) * 100, 1) : 0,
            ];
        }
        return $out;
    }
}
