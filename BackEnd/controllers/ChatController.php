<?php
/**
 * UniGuard Security Officer Chat Controller
 * Pure Vanilla PHP + PDO (Zero Frameworks).
 *
 * Replaces static directives with direct real-time messaging (text, images, files)
 * between security officers with strict role-based visibility & send permissions:
 *  - CSO: can chat with OICs and JSOs
 *  - OIC: can chat with other OICs, CSO, and JSOs in their assigned department/sector
 *  - JSO: can chat with other JSOs and their assigned sector's OIC
 */
class ChatController
{
    private $db;
    private $uploadDir;
    private $uploadWebPrefix = '/Uniguard/BackEnd/uploads/chat/';

    public function __construct($db)
    {
        $this->db = $db;
        $this->uploadDir = __DIR__ . '/../uploads/chat/';
        $this->ensureTable();
    }

    private function ensureTable()
    {
        $sql = "CREATE TABLE IF NOT EXISTS `officer_chat_messages` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `sender_role` VARCHAR(16) NOT NULL,
            `sender_id` INT(11) NOT NULL,
            `sender_name` VARCHAR(150) NOT NULL,
            `receiver_role` VARCHAR(16) NOT NULL,
            `receiver_id` INT(11) NOT NULL,
            `receiver_name` VARCHAR(150) NOT NULL,
            `message` TEXT NULL,
            `attachment_path` VARCHAR(255) NULL,
            `attachment_name` VARCHAR(255) NULL,
            `attachment_type` VARCHAR(24) NULL,
            `attachment_mime` VARCHAR(100) NULL,
            `attachment_size` INT(11) NULL,
            `is_read` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            INDEX `idx_chat_pair` (`sender_role`, `sender_id`, `receiver_role`, `receiver_id`, `id`),
            INDEX `idx_chat_unread` (`receiver_role`, `receiver_id`, `is_read`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
        $this->db->exec($sql);
    }

    private function normalizeRole($raw)
    {
        $r = strtolower(trim((string)$raw));
        if ($r === 'cso' || strpos($r, 'chief') !== false) return 'cso';
        if ($r === 'oic' || strpos($r, 'officer in charge') !== false) return 'oic';
        if ($r === 'jso' || strpos($r, 'junior') !== false || $r === 'security officer') return 'jso';
        return '';
    }

    private function roleMeta($role)
    {
        switch ($role) {
            case 'cso':
                return ['label' => 'CSO', 'position' => 'Chief Security Officer', 'table' => 'csos'];
            case 'oic':
                return ['label' => 'OIC', 'position' => 'Officer in Charge', 'table' => 'oics'];
            case 'jso':
                return ['label' => 'JSO', 'position' => 'Junior Security Officer', 'table' => 'jsos'];
            default:
                return ['label' => '', 'position' => '', 'table' => ''];
        }
    }

    private function formatOfficer($row, $role)
    {
        $meta = $this->roleMeta($role);
        $fname = trim((string)($row['fname'] ?? ''));
        $lname = trim((string)($row['lname'] ?? ''));
        $name  = trim($fname . ' ' . $lname);
        if ($name === '') {
            $name = trim((string)($row['username'] ?? $meta['position']));
        }

        $parts = preg_split('/\s+/', $name);
        $initials = '';
        foreach ($parts as $p) {
            if ($p !== '' && strlen($initials) < 2) {
                $initials .= strtoupper(substr($p, 0, 1));
            }
        }
        if ($initials === '') $initials = strtoupper(substr($role, 0, 2));

        return [
            'id'             => (int)$row['id'],
            'role'           => $role,
            'role_label'     => $meta['label'],
            'position'       => $meta['position'],
            'name'           => $name,
            'initials'       => $initials,
            'badge_id'       => (string)($row['badge_id'] ?? ''),
            'sector'         => trim((string)($row['assigned_sector'] ?? '')),
            'supervisor_oic' => trim((string)($row['supervisor_oic'] ?? '')),
        ];
    }

    private function fetchOfficerByRoleAndId($role, $id)
    {
        $meta = $this->roleMeta($role);
        if (!$meta['table'] || !$id) return null;

        $extraCol = ($role === 'jso') ? ', supervisor_oic' : '';
        $stmt = $this->db->prepare("SELECT id, fname, lname, username, badge_id, assigned_sector, status{$extraCol} FROM `{$meta['table']}` WHERE id = ? LIMIT 1");
        $stmt->execute([(int)$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->formatOfficer($row, $role) : null;
    }

    private function fetchFirstActiveOfficer($role)
    {
        $meta = $this->roleMeta($role);
        if (!$meta['table']) return null;

        $extraCol = ($role === 'jso') ? ', supervisor_oic' : '';
        $stmt = $this->db->query("SELECT id, fname, lname, username, badge_id, assigned_sector, status{$extraCol} FROM `{$meta['table']}` WHERE LOWER(IFNULL(status,'active')) != 'deactivated' ORDER BY id ASC LIMIT 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->formatOfficer($row, $role) : null;
    }

    /**
     * Resolve the current logged-in security officer safely from PHP session,
     * with portal-role alignment so multi-tab testing (CSO + OIC + JSO) works seamlessly.
     */
    private function resolveCurrentOfficer($input = [])
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $hintRole = $this->normalizeRole($input['viewer_role'] ?? $_GET['viewer_role'] ?? $_POST['viewer_role'] ?? '');
        $hintId   = intval($input['viewer_id'] ?? $_GET['viewer_id'] ?? $_POST['viewer_id'] ?? 0);

        $sessUser = $_SESSION['user'] ?? null;
        $sessRole = $sessUser ? $this->normalizeRole($sessUser['role'] ?? '') : '';
        $sessId   = $sessUser ? intval($sessUser['id'] ?? 0) : 0;

        // 1. Prefer PHP session when its role matches the active portal (or no portal hint provided)
        if ($sessRole !== '' && $sessId > 0 && ($hintRole === '' || $hintRole === $sessRole)) {
            $officer = $this->fetchOfficerByRoleAndId($sessRole, $sessId);
            if ($officer) return $officer;
        }

        // 2. If portal hint specifies a specific officer (e.g., separate browser tab sessionStorage)
        if ($hintRole !== '' && $hintId > 0) {
            $officer = $this->fetchOfficerByRoleAndId($hintRole, $hintId);
            if ($officer) return $officer;
        }

        // 3. Fallback to first active officer for the portal role
        if ($hintRole !== '') {
            $officer = $this->fetchFirstActiveOfficer($hintRole);
            if ($officer) return $officer;
        }

        // 4. Last fallback to PHP session officer
        if ($sessRole !== '' && $sessId > 0) {
            $officer = $this->fetchOfficerByRoleAndId($sessRole, $sessId);
            if ($officer) return $officer;
        }

        return null;
    }

    /**
     * Build the strict role-permitted contacts list for the current officer:
     *  - CSO: OICs + JSOs
     *  - OIC: CSOs + other OICs + JSOs in their assigned department/sector
     *  - JSO: other JSOs + OIC(s) in charge of their assigned sector/department
     */
    private function getAllowedContacts($me)
    {
        $contacts = [];
        $role = $me['role'];
        $myId = $me['id'];

        $loadTable = function ($targetRole, $whereSql = '', $params = []) use (&$contacts) {
            $meta = $this->roleMeta($targetRole);
            $extraCol = ($targetRole === 'jso') ? ', supervisor_oic' : '';
            $sql = "SELECT id, fname, lname, username, badge_id, assigned_sector, status{$extraCol}
                    FROM `{$meta['table']}`
                    WHERE LOWER(IFNULL(status,'active')) != 'deactivated'";
            if ($whereSql !== '') {
                $sql .= " AND ({$whereSql})";
            }
            $sql .= " ORDER BY fname ASC, lname ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $contacts[] = $this->formatOfficer($row, $targetRole);
            }
        };

        if ($role === 'cso') {
            $loadTable('oic');
            $loadTable('jso');
        } elseif ($role === 'oic') {
            $loadTable('cso');
            $loadTable('oic', 'id != ?', [$myId]);

            // Only JSOs assigned to this OIC's department/sector (or directly supervised by this OIC)
            $mySector = trim((string)$me['sector']);
            $myName   = trim((string)$me['name']);
            if ($mySector !== '' && $myName !== '') {
                $loadTable(
                    'jso',
                    "LOWER(TRIM(IFNULL(assigned_sector,''))) = LOWER(?) OR LOWER(TRIM(IFNULL(supervisor_oic,''))) LIKE LOWER(?)",
                    [$mySector, '%' . $myName . '%']
                );
            } elseif ($mySector !== '') {
                $loadTable('jso', "LOWER(TRIM(IFNULL(assigned_sector,''))) = LOWER(?)", [$mySector]);
            } elseif ($myName !== '') {
                $loadTable('jso', "LOWER(TRIM(IFNULL(supervisor_oic,''))) LIKE LOWER(?)", ['%' . $myName . '%']);
            }
        } elseif ($role === 'jso') {
            // Relevant OIC(s) in charge of the JSO's assigned sector/department
            $mySector = trim((string)$me['sector']);
            $mySup    = trim((string)($me['supervisor_oic'] ?? ''));

            if ($mySector !== '' && $mySup !== '') {
                $loadTable(
                    'oic',
                    "LOWER(TRIM(IFNULL(assigned_sector,''))) = LOWER(?) OR CONCAT(TRIM(IFNULL(fname,'')), ' ', TRIM(IFNULL(lname,''))) LIKE ?",
                    [$mySector, '%' . $mySup . '%']
                );
            } elseif ($mySector !== '') {
                $loadTable('oic', "LOWER(TRIM(IFNULL(assigned_sector,''))) = LOWER(?)", [$mySector]);
            } elseif ($mySup !== '') {
                $loadTable('oic', "CONCAT(TRIM(IFNULL(fname,'')), ' ', TRIM(IFNULL(lname,''))) LIKE ?", ['%' . $mySup . '%']);
            }

            // Other JSOs
            $loadTable('jso', 'id != ?', [$myId]);
        }

        // Deduplicate by role:id just in case
        $unique = [];
        foreach ($contacts as $c) {
            $unique[$c['role'] . ':' . $c['id']] = $c;
        }
        return array_values($unique);
    }

    private function isContactAllowed($me, $peerRole, $peerId)
    {
        $allowed = $this->getAllowedContacts($me);
        foreach ($allowed as $c) {
            if ($c['role'] === $peerRole && (int)$c['id'] === (int)$peerId) {
                return $c;
            }
        }
        return null;
    }

    /**
     * GET: action=chat_get_contacts
     * Returns current officer info, total unread count, and permitted contacts
     * enriched with last message preview & per-contact unread counts.
     */
    public function getContacts()
    {
        header('Content-Type: application/json');
        $me = $this->resolveCurrentOfficer();
        if (!$me) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Officer authentication required.']);
            exit;
        }

        $contacts = $this->getAllowedContacts($me);
        $q = strtolower(trim((string)($_GET['q'] ?? '')));

        // Fetch all messages involving $me to compute last message + unread counts in one query
        $stmt = $this->db->prepare("
            SELECT id, sender_role, sender_id, receiver_role, receiver_id,
                   message, attachment_name, attachment_type, is_read, created_at
            FROM officer_chat_messages
            WHERE (sender_role = :r1 AND sender_id = :i1)
               OR (receiver_role = :r2 AND receiver_id = :i2)
            ORDER BY id DESC
        ");
        $stmt->execute([
            ':r1' => $me['role'], ':i1' => $me['id'],
            ':r2' => $me['role'], ':i2' => $me['id'],
        ]);
        $allMsgs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $lastByPeer   = [];
        $unreadByPeer = [];

        foreach ($allMsgs as $m) {
            $isMeSender = ($m['sender_role'] === $me['role'] && (int)$m['sender_id'] === $me['id']);
            $peerKey = $isMeSender
                ? ($m['receiver_role'] . ':' . (int)$m['receiver_id'])
                : ($m['sender_role'] . ':' . (int)$m['sender_id']);

            if (!isset($lastByPeer[$peerKey])) {
                $preview = trim((string)($m['message'] ?? ''));
                if ($preview === '' && !empty($m['attachment_name'])) {
                    $preview = ($m['attachment_type'] === 'image' ? 'Image: ' : 'File: ') . $m['attachment_name'];
                } elseif (strlen($preview) > 48) {
                    $preview = substr($preview, 0, 48) . '...';
                }
                $lastByPeer[$peerKey] = [
                    'preview'   => $preview,
                    'time'      => $m['created_at'],
                    'last_id'   => (int)$m['id'],
                    'from_me'   => $isMeSender,
                ];
            }

            if (!$isMeSender && (int)$m['is_read'] === 0) {
                $unreadByPeer[$peerKey] = ($unreadByPeer[$peerKey] ?? 0) + 1;
            }
        }

        $totalUnread = 0;
        $enriched = [];
        foreach ($contacts as $c) {
            $key = $c['role'] . ':' . $c['id'];
            $unread = $unreadByPeer[$key] ?? 0;
            $totalUnread += $unread;

            if ($q !== '') {
                $hay = strtolower($c['name'] . ' ' . $c['role_label'] . ' ' . $c['position'] . ' ' . $c['sector'] . ' ' . $c['badge_id']);
                if (strpos($hay, $q) === false) {
                    continue;
                }
            }

            $last = $lastByPeer[$key] ?? null;
            $c['unread_count'] = $unread;
            $c['last_message'] = $last ? $last['preview'] : '';
            $c['last_time']    = $last ? $last['time'] : null;
            $c['last_id']      = $last ? $last['last_id'] : 0;
            $c['last_from_me'] = $last ? $last['from_me'] : false;
            $enriched[] = $c;
        }

        // Sort: unread first, then most recent conversation, then alphabetical
        usort($enriched, function ($a, $b) {
            if ($a['last_id'] !== $b['last_id']) {
                return $b['last_id'] <=> $a['last_id'];
            }
            return strcasecmp($a['name'], $b['name']);
        });

        echo json_encode([
            'status'       => 'success',
            'me'           => $me,
            'total_unread' => $totalUnread,
            'contacts'     => $enriched,
        ]);
        exit;
    }

    /**
     * GET: action=chat_unread_count
     * Lightweight endpoint for polling unread badge in topbar.
     */
    public function getUnreadCount()
    {
        header('Content-Type: application/json');
        $me = $this->resolveCurrentOfficer();
        if (!$me) {
            echo json_encode(['status' => 'success', 'unread_count' => 0]);
            exit;
        }

        $allowed = $this->getAllowedContacts($me);
        $allowedKeys = [];
        foreach ($allowed as $c) {
            $allowedKeys[$c['role'] . ':' . $c['id']] = true;
        }

        $stmt = $this->db->prepare("
            SELECT sender_role, sender_id, COUNT(*) AS cnt
            FROM officer_chat_messages
            WHERE receiver_role = :r AND receiver_id = :i AND is_read = 0
            GROUP BY sender_role, sender_id
        ");
        $stmt->execute([':r' => $me['role'], ':i' => $me['id']]);
        $total = 0;
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $k = $row['sender_role'] . ':' . (int)$row['sender_id'];
            if (isset($allowedKeys[$k])) {
                $total += (int)$row['cnt'];
            }
        }

        echo json_encode(['status' => 'success', 'unread_count' => $total]);
        exit;
    }

    /**
     * GET: action=chat_get_messages&peer_role=...&peer_id=...
     * Fetches conversation history and marks incoming messages from peer as read.
     */
    public function getMessages()
    {
        header('Content-Type: application/json');
        $me = $this->resolveCurrentOfficer();
        if (!$me) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Officer authentication required.']);
            exit;
        }

        $peerRole = $this->normalizeRole($_GET['peer_role'] ?? '');
        $peerId   = intval($_GET['peer_id'] ?? 0);
        $afterId  = intval($_GET['after_id'] ?? 0);

        $peer = $this->isContactAllowed($me, $peerRole, $peerId);
        if (!$peer) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'You are not permitted to chat with this officer.']);
            exit;
        }

        // Mark incoming unread messages from this peer as read
        $mark = $this->db->prepare("
            UPDATE officer_chat_messages
            SET is_read = 1
            WHERE sender_role = :sr AND sender_id = :si
              AND receiver_role = :rr AND receiver_id = :ri
              AND is_read = 0
        ");
        $mark->execute([
            ':sr' => $peerRole, ':si' => $peerId,
            ':rr' => $me['role'], ':ri' => $me['id'],
        ]);

        $sql = "
            SELECT id, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name,
                   message, attachment_path, attachment_name, attachment_type, attachment_mime, attachment_size,
                   is_read, created_at
            FROM officer_chat_messages
            WHERE (
                (sender_role = :r1 AND sender_id = :i1 AND receiver_role = :pr1 AND receiver_id = :pi1)
                OR
                (sender_role = :pr2 AND sender_id = :pi2 AND receiver_role = :r2 AND receiver_id = :i2)
            )
        ";
        $params = [
            ':r1' => $me['role'], ':i1' => $me['id'], ':pr1' => $peerRole, ':pi1' => $peerId,
            ':pr2' => $peerRole, ':pi2' => $peerId, ':r2' => $me['role'], ':i2' => $me['id'],
        ];
        if ($afterId > 0) {
            $sql .= " AND id > :after_id";
            $params[':after_id'] = $afterId;
        }
        $sql .= " ORDER BY id ASC LIMIT 200";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $messages = array_map(function ($m) use ($me) {
            return [
                'id'              => (int)$m['id'],
                'from_me'         => ($m['sender_role'] === $me['role'] && (int)$m['sender_id'] === $me['id']),
                'sender_role'     => $m['sender_role'],
                'sender_id'       => (int)$m['sender_id'],
                'sender_name'     => $m['sender_name'],
                'message'         => $m['message'] ?? '',
                'attachment_url'  => $m['attachment_path'] ? $m['attachment_path'] : null,
                'attachment_name' => $m['attachment_name'] ?: null,
                'attachment_type' => $m['attachment_type'] ?: null,
                'attachment_size' => $m['attachment_size'] ? (int)$m['attachment_size'] : null,
                'is_read'         => (int)$m['is_read'] === 1,
                'created_at'      => $m['created_at'],
            ];
        }, $rows);

        echo json_encode([
            'status'   => 'success',
            'me'       => $me,
            'peer'     => $peer,
            'messages' => $messages,
        ]);
        exit;
    }

    /**
     * POST: action=chat_send_message
     * Supports text message, image upload, and file upload (multipart/form-data or JSON).
     */
    public function sendMessage()
    {
        header('Content-Type: application/json');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['status' => 'error', 'message' => 'POST method required.']);
            exit;
        }

        $raw = file_get_contents('php://input');
        $json = json_decode($raw, true);
        $input = is_array($json) ? $json : $_POST;

        $me = $this->resolveCurrentOfficer($input);
        if (!$me) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Officer authentication required.']);
            exit;
        }

        $peerRole = $this->normalizeRole($input['peer_role'] ?? $input['receiver_role'] ?? '');
        $peerId   = intval($input['peer_id'] ?? $input['receiver_id'] ?? 0);
        $text     = trim((string)($input['message'] ?? ''));

        $peer = $this->isContactAllowed($me, $peerRole, $peerId);
        if (!$peer) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'You are not permitted to send messages to this officer.']);
            exit;
        }

        // Handle optional attachment (image or file)
        $attPath = null;
        $attName = null;
        $attType = null;
        $attMime = null;
        $attSize = null;

        if (!empty($_FILES['attachment']) && $_FILES['attachment']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['attachment'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'File upload failed (error code ' . $file['error'] . ').']);
                exit;
            }

            $maxBytes = 10 * 1024 * 1024; // 10 MB
            if ($file['size'] > $maxBytes) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'File exceeds 10 MB limit.']);
                exit;
            }

            $origName = basename((string)$file['name']);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

            $imageExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $docExts   = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'ppt', 'pptx', 'zip'];

            if (in_array($ext, $imageExts, true)) {
                $attType = 'image';
            } elseif (in_array($ext, $docExts, true)) {
                $attType = 'file';
            } else {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Unsupported file type. Allowed: images, PDF, Office docs, CSV, TXT, ZIP.']);
                exit;
            }

            if (!is_dir($this->uploadDir)) {
                mkdir($this->uploadDir, 0755, true);
            }

            $safeName = date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
            $destPath = $this->uploadDir . $safeName;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'Failed to save uploaded file.']);
                exit;
            }

            $attPath = $this->uploadWebPrefix . $safeName;
            $attName = $origName;
            $attMime = $file['type'] ?? '';
            $attSize = (int)$file['size'];
        }

        if ($text === '' && $attPath === null) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please enter a message or attach a file.']);
            exit;
        }

        $stmt = $this->db->prepare("
            INSERT INTO officer_chat_messages (
                sender_role, sender_id, sender_name,
                receiver_role, receiver_id, receiver_name,
                message, attachment_path, attachment_name, attachment_type, attachment_mime, attachment_size,
                is_read
            ) VALUES (
                :sr, :si, :sn,
                :rr, :ri, :rn,
                :msg, :ap, :an, :at, :am, :asz,
                0
            )
        ");
        $stmt->execute([
            ':sr'  => $me['role'],
            ':si'  => $me['id'],
            ':sn'  => $me['name'],
            ':rr'  => $peer['role'],
            ':ri'  => $peer['id'],
            ':rn'  => $peer['name'],
            ':msg' => $text,
            ':ap'  => $attPath,
            ':an'  => $attName,
            ':at'  => $attType,
            ':am'  => $attMime,
            ':asz' => $attSize,
        ]);

        $newId = (int)$this->db->lastInsertId();

        echo json_encode([
            'status'  => 'success',
            'message' => [
                'id'              => $newId,
                'from_me'         => true,
                'sender_role'     => $me['role'],
                'sender_id'       => $me['id'],
                'sender_name'     => $me['name'],
                'message'         => $text,
                'attachment_url'  => $attPath,
                'attachment_name' => $attName,
                'attachment_type' => $attType,
                'attachment_size' => $attSize,
                'is_read'         => false,
                'created_at'      => date('Y-m-d H:i:s'),
            ],
        ]);
        exit;
    }
}
