<?php
/**
 * Report Controller - Coordinates Report APIs
 */
require_once __DIR__ . '/../models/Report.php';
require_once __DIR__ . '/../services/AiReportEngine.php';

class ReportController
{
    private $reportModel;

    public function __construct()
    {
        $this->reportModel = new Report();
    }

    /**
     * GET: Fetch Aggregated Live Security Statistics
     */
    public function getReportStats()
    {
        header('Content-Type: application/json');

        $scope = $_GET['scope'] ?? 'department'; // 'department' or 'summary'
        $dept = $_GET['dept'] ?? null;
        $frequency = $_GET['frequency'] ?? 'Monthly'; // 'Daily', 'Monthly', 'Annually'
        $startDate = $_GET['start_date'] ?? null;
        $endDate = $_GET['end_date'] ?? null;

        $stats = $this->reportModel->getSecurityStats($scope, $dept, $frequency, $startDate, $endDate);

        echo json_encode([
            'status' => 'success',
            'data' => $stats
        ]);
        exit;
    }

    /**
     * POST: Submit / Dispatch Report (Supports File Upload & System Generated PDFs)
     */
    public function submitReport()
    {
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
            exit;
        }

        // Handle JSON or Form-Data
        $contentType = $_SERVER["CONTENT_TYPE"] ?? '';
        $data = [];

        if (strpos($contentType, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true) ?: [];
        } else {
            $data = $_POST;
        }

        $title = trim($data['title'] ?? '');
        if (empty($title)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Report title is required.']);
            exit;
        }

        $reportScope = $data['report_scope'] ?? 'department';
        $frequency = ucfirst($data['frequency'] ?? 'Monthly');
        $period = $data['period'] ?? date('Y-m-d');
        $dept = $data['dept'] ?? ($reportScope === 'summary' ? 'All University Sectors' : 'Main Gate Complex');
        $oicName = $data['oic_name'] ?? 'Officer In Charge';
        $submittedByRole = $data['submitted_by_role'] ?? ($reportScope === 'summary' ? 'cso' : 'oic');
        $submittedByName = $data['submitted_by_name'] ?? ($reportScope === 'summary' ? 'CSO Chief Security Officer' : $oicName);
        $recipient = $data['recipient'] ?? ($reportScope === 'summary' ? 'University Management' : 'Chief Security Officer');
        $summary = $data['summary'] ?? '';
        $generatedType = $data['generated_type'] ?? 'uploaded_pdf';
        $statsData = $data['stats_data'] ?? null;

        $fileName = 'Report.pdf';
        $fileUrl = '';

        // 1. File Upload Processing
        $uploadDir = __DIR__ . '/../../uploads/reports/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        if (isset($_FILES['report_file']) && $_FILES['report_file']['error'] === UPLOAD_ERR_OK) {
            $origName = basename($_FILES['report_file']['name']);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $safeName = 'REP_' . date('Ymd_His') . '_' . mt_rand(100, 999) . '.' . ($ext ?: 'pdf');
            $targetPath = $uploadDir . $safeName;

            if (move_uploaded_file($_FILES['report_file']['tmp_name'], $targetPath)) {
                $fileName = $origName;
                $fileUrl = '/Uniguard/uploads/reports/' . $safeName;
                $generatedType = 'uploaded_pdf';
            }
        } elseif (!empty($data['pdf_base64'])) {
            // Base64 system generated PDF upload
            $base64Data = $data['pdf_base64'];
            if (strpos($base64Data, ',') !== false) {
                $base64Data = substr($base64Data, strpos($base64Data, ',') + 1);
            }
            $base64Data = str_replace(' ', '+', $base64Data);
            $pdfBytes = base64_decode($base64Data);
            if ($pdfBytes) {
                $cleanTitle = preg_replace('/[^a-zA-Z0-9_-]/', '_', $title);
                $safeName = 'SYS_REP_' . $cleanTitle . '_' . date('Ymd_His') . '.pdf';
                file_put_contents($uploadDir . $safeName, $pdfBytes);
                $fileName = ($data['file_name'] ?? ($title . '.pdf'));
                $fileUrl = '/Uniguard/uploads/reports/' . $safeName;
                $generatedType = 'system_generated';
            }
        } elseif (!empty($data['file_name'])) {
            $fileName = $data['file_name'];
            $fileUrl = $data['file_url'] ?? '';
        }

        $reportRecord = [
            'title' => $title,
            'report_scope' => $reportScope,
            'frequency' => $frequency,
            'period' => $period,
            'dept' => $dept,
            'oic_name' => $oicName,
            'submitted_by_role' => $submittedByRole,
            'submitted_by_name' => $submittedByName,
            'recipient' => $recipient,
            'report_date' => date('Y-m-d'),
            'status' => ($reportScope === 'summary' ? 'Sent to University Management' : 'Submitted to CSO'),
            'summary' => $summary,
            'generated_type' => $generatedType,
            'file_name' => $fileName,
            'file_url' => $fileUrl,
            'stats_data' => $statsData
        ];

        $res = $this->reportModel->create($reportRecord);

        if ($res) {
            echo json_encode([
                'status' => 'success',
                'message' => 'Report successfully submitted and dispatched.',
                'data' => $res
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to save report to database.'
            ]);
        }
        exit;
    }

    /**
     * GET: Fetch Reports
     */
    public function getReports()
    {
        header('Content-Type: application/json');

        $filters = [
            'report_scope' => $_GET['scope'] ?? null, // 'department' or 'summary'
            'frequency' => $_GET['frequency'] ?? null, // 'Daily', 'Monthly', 'Annually'
            'dept' => $_GET['dept'] ?? null,
            'oic_name' => $_GET['oic_name'] ?? null,
            'recipient' => $_GET['recipient'] ?? null,
            'search' => $_GET['search'] ?? null
        ];

        $reports = $this->reportModel->getAll($filters);

        echo json_encode([
            'status' => 'success',
            'data' => $reports
        ]);
        exit;
    }

    /**
     * POST: Update Report Status (e.g. CSO Reviews OIC report)
     */
    public function updateReportStatus()
    {
        header('Content-Type: application/json');

        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $id = $input['id'] ?? null;
        $status = $input['status'] ?? 'Reviewed by CSO';
        $csoRemarks = $input['remarks'] ?? null;

        if (!$id) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Report ID is required.']);
            exit;
        }

        $ok = $this->reportModel->updateStatus($id, $status, null, $csoRemarks);

        if ($ok) {
            echo json_encode([
                'status' => 'success',
                'message' => "Report status successfully updated to '{$status}'."
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to update report status.']);
        }
        exit;
    }

    /**
     * POST / DELETE: Delete Report
     */
    public function deleteReport()
    {
        header('Content-Type: application/json');
        $id = $_GET['id'] ?? ($_POST['id'] ?? null);

        if (!$id) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Report ID required.']);
            exit;
        }

        $ok = $this->reportModel->delete($id);
        if ($ok) {
            echo json_encode(['status' => 'success', 'message' => 'Report permanently deleted.']);
        } else {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to delete report.']);
        }
        exit;
    }

    /**
     * GET: Automatically generate (or fetch cached) Monthly / Annual AI Security Report
     * directly from live MySQL security tables — zero manual uploads required.
     */
    public function getAutoReport()
    {
        header('Content-Type: application/json');

        $frequency = $_GET['frequency'] ?? 'Monthly';
        $frequency = (strcasecmp($frequency, 'Annually') === 0 || strcasecmp($frequency, 'Annual') === 0)
            ? 'Annually'
            : 'Monthly';

        $year    = intval($_GET['year'] ?? date('Y'));
        $month   = ($frequency === 'Monthly') ? intval($_GET['month'] ?? date('n')) : null;
        $scope   = ($_GET['scope'] ?? 'campus') === 'sector' ? 'sector' : 'campus';
        $sector  = trim((string)($_GET['sector'] ?? ''));
        $refresh = !empty($_GET['refresh']) && $_GET['refresh'] !== '0' && $_GET['refresh'] !== 'false';

        if ($scope === 'sector' && ($sector === '' || strcasecmp($sector, 'All') === 0 || strcasecmp($sector, 'All Campus Sectors') === 0)) {
            $scope  = 'campus';
            $sector = '';
        }

        $periodKey = ($frequency === 'Annually')
            ? sprintf('%04d', $year)
            : sprintf('%04d-%02d', $year, max(1, min(12, $month)));
        $scopeTag = $scope === 'sector'
            ? 'SEC-' . strtoupper(substr(md5(strtolower($sector)), 0, 6))
            : 'CAMPUS';
        $freqTag  = $frequency === 'Annually' ? 'A' : 'M';
        $code     = "AUTO-{$scopeTag}-{$freqTag}-{$periodKey}";

        $isCurrentPeriod = ($frequency === 'Annually' && $year === intval(date('Y')))
            || ($frequency === 'Monthly' && $year === intval(date('Y')) && $month === intval(date('n')));

        $cachedRow = !$refresh ? $this->reportModel->findByCode($code) : null;
        if ($cachedRow && !empty($cachedRow['payload'])) {
            $ageSeconds = time() - strtotime($cachedRow['created_at']);
            // Keep current-period reports fresh automatically (auto-refresh after 5 mins)
            if (!$isCurrentPeriod || $ageSeconds < 300) {
                echo json_encode([
                    'status' => 'success',
                    'cached' => true,
                    'data'   => $cachedRow['payload'],
                ]);
                exit;
            }
        }

        $engine  = new AiReportEngine($this->reportModel->getConnection());
        $payload = $engine->generate($frequency, $year, $month, $scope, $sector);
        $this->reportModel->upsertAutoReport($payload);

        echo json_encode([
            'status' => 'success',
            'cached' => false,
            'data'   => $payload,
        ]);
        exit;
    }

    /**
     * GET: List available reporting months/years/sectors and auto-generated archive.
     * Automatically ensures current Monthly and Annual reports are pre-generated in DB.
     */
    public function getAutoReportArchive()
    {
        header('Content-Type: application/json');

        $scope  = ($_GET['scope'] ?? 'campus') === 'sector' ? 'sector' : 'campus';
        $sector = trim((string)($_GET['sector'] ?? ''));
        if ($scope === 'sector' && ($sector === '' || strcasecmp($sector, 'All') === 0 || strcasecmp($sector, 'All Campus Sectors') === 0)) {
            $scope  = 'campus';
            $sector = '';
        }

        $engine  = new AiReportEngine($this->reportModel->getConnection());
        $options = $engine->getAvailableOptions($sector);

        // Automatically ensure current month & current year reports exist in DB
        $curYear  = intval(date('Y'));
        $curMonth = intval(date('n'));
        $scopeTag = $scope === 'sector'
            ? 'SEC-' . strtoupper(substr(md5(strtolower($sector)), 0, 6))
            : 'CAMPUS';

        $monthlyCode = sprintf('AUTO-%s-M-%04d-%02d', $scopeTag, $curYear, $curMonth);
        if (!$this->reportModel->findByCode($monthlyCode)) {
            $p = $engine->generate('Monthly', $curYear, $curMonth, $scope, $sector);
            $this->reportModel->upsertAutoReport($p);
        }

        $annualCode = sprintf('AUTO-%s-A-%04d', $scopeTag, $curYear);
        if (!$this->reportModel->findByCode($annualCode)) {
            $p = $engine->generate('Annually', $curYear, null, $scope, $sector);
            $this->reportModel->upsertAutoReport($p);
        }

        $archive = $this->reportModel->getAutoReportArchive($scope, $sector);

        echo json_encode([
            'status'  => 'success',
            'options' => $options,
            'archive' => $archive,
        ]);
        exit;
    }
}
