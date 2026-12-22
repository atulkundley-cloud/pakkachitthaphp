<?php
declare(strict_types=1);

class ConstructionController
{
    public static function dashboard(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];

        $projects = Database::fetchAll("SELECT * FROM `ConstructionProject` WHERE businessId = ? AND isActive = 1 ORDER BY createdAt DESC", [$bizId]);
        $sites = Database::fetchAll("SELECT * FROM `ConstructionSite` WHERE businessId = ? AND isActive = 1", [$bizId]);
        $expenses = Database::fetchAll("SELECT * FROM `ConstructionExpense` WHERE businessId = ?", [$bizId]);
        $bills = Database::fetchAll("SELECT * FROM `ConstructionBill` WHERE businessId = ?", [$bizId]);

        $activeSites = count(array_filter($sites, fn($s) => strtoupper((string)$s['status']) === 'ACTIVE'));
        $completedProjects = count(array_filter($projects, fn($p) => strtoupper((string)$p['status']) === 'COMPLETED'));
        $totalProjectValue = array_sum(array_map(fn($p) => (float)$p['contractAmount'], $projects));

        $matExp = 0.0;
        $labExp = 0.0;
        $machExp = 0.0;
        $otherExp = 0.0;
        foreach ($expenses as $e) {
            $cat = strtoupper((string)$e['category']);
            $amt = (float)$e['amount'];
            if ($cat === 'MATERIAL') $matExp += $amt;
            elseif ($cat === 'LABOUR' || $cat === 'CONTRACTOR') $labExp += $amt;
            elseif ($cat === 'MACHINERY') $machExp += $amt;
            else $otherExp += $amt;
        }
        $totalExpenses = round($matExp + $labExp + $machExp + $otherExp, 2);

        $received = 0.0;
        $pending = 0.0;
        foreach ($bills as $b) {
            $received += (float)$b['paidAmount'];
            $pending += max(0.0, (float)$b['balanceDue']);
        }

        Helpers::jsonResponse([
            'success' => true,
            'summary' => [
                'totalProjects' => count($projects),
                'activeSites' => $activeSites,
                'completedProjects' => $completedProjects,
                'totalProjectValue' => round($totalProjectValue, 2),
                'materialExpenses' => round($matExp, 2),
                'labourExpenses' => round($labExp, 2),
                'machineryExpenses' => round($machExp, 2),
                'otherExpenses' => round($otherExp, 2),
                'paymentsReceived' => round($received, 2),
                'pendingPayments' => round($pending, 2),
                'overallProfitability' => round($received - $totalExpenses, 2),
            ],
            'projects' => array_slice($projects, 0, 10),
        ]);
    }

    public static function listProjects(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `ConstructionProject` WHERE businessId = ? AND isActive = 1 ORDER BY createdAt DESC", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'projects' => $rows]);
    }

    public static function saveProject(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') Helpers::errorResponse('Project name is required.', 400);
        $now = Database::now();
        $data = [
            'name' => $name,
            'clientName' => $body['clientName'] ?? null,
            'siteAddress' => $body['siteAddress'] ?? null,
            'startDate' => !empty($body['startDate']) ? substr((string)$body['startDate'], 0, 10) . ' 00:00:00.000' : $now,
            'expectedEndDate' => !empty($body['expectedEndDate']) ? substr((string)$body['expectedEndDate'], 0, 10) . ' 00:00:00.000' : null,
            'contractAmount' => round((float)($body['contractAmount'] ?? 0), 2),
            'projectType' => strtoupper(trim((string)($body['projectType'] ?? 'BUILDING'))),
            'managerName' => $body['managerName'] ?? null,
            'status' => strtoupper(trim((string)($body['status'] ?? 'ACTIVE'))),
            'description' => $body['description'] ?? null,
            'updatedAt' => $now,
        ];
        if (!empty($body['id'])) {
            Database::updateById('ConstructionProject', (string)$body['id'], $data);
            $id = (string)$body['id'];
        } else {
            $count = (int)Database::fetchColumn("SELECT COUNT(*) FROM `ConstructionProject` WHERE businessId = ?", [$bizId]);
            $data['id'] = Database::cuid();
            $data['businessId'] = $bizId;
            $data['projectCode'] = sprintf('PRJ-%s-%04d', gmdate('Y'), $count + 1);
            $data['isActive'] = true;
            $data['createdAt'] = $now;
            $id = Database::insert('ConstructionProject', $data);
        }
        Helpers::jsonResponse(['success' => true, 'project' => Database::fetch("SELECT * FROM `ConstructionProject` WHERE id = ?", [$id])], 201);
    }

    public static function listSites(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT s.*, p.name AS projectName
             FROM `ConstructionSite` s LEFT JOIN `ConstructionProject` p ON p.id = s.projectId
             WHERE s.businessId = ? AND s.isActive = 1 ORDER BY s.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'sites' => $rows]);
    }

    public static function saveSite(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $projectId = trim((string)($body['projectId'] ?? ''));
        $name = trim((string)($body['name'] ?? ''));
        if ($projectId === '' || $name === '') Helpers::errorResponse('Project and site name are required.', 400);
        $now = Database::now();
        $id = Database::insert('ConstructionSite', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'projectId' => $projectId,
            'name' => $name,
            'location' => $body['location'] ?? null,
            'supervisorName' => $body['supervisorName'] ?? null,
            'status' => strtoupper(trim((string)($body['status'] ?? 'ACTIVE'))),
            'isActive' => true,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'site' => Database::fetch("SELECT * FROM `ConstructionSite` WHERE id = ?", [$id])], 201);
    }

    public static function listMaterials(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $materials = Database::fetchAll("SELECT * FROM `ConstructionMaterial` WHERE businessId = ? AND isActive = 1 ORDER BY name ASC", [$bizId]);
        $txns = Database::fetchAll(
            "SELECT t.*, m.name AS materialName, p.name AS projectName, s.name AS siteName
             FROM `ConstructionStockTxn` t
             LEFT JOIN `ConstructionMaterial` m ON m.id = t.materialId
             LEFT JOIN `ConstructionProject` p ON p.id = t.projectId
             LEFT JOIN `ConstructionSite` s ON s.id = t.siteId
             WHERE t.businessId = ? ORDER BY t.txnDate DESC, t.createdAt DESC LIMIT 100",
            [$bizId]
        );
        Helpers::jsonResponse(['success' => true, 'materials' => $materials, 'transactions' => $txns]);
    }

    public static function saveMaterial(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') Helpers::errorResponse('Material name is required.', 400);
        $opening = (float)($body['openingStock'] ?? 0);
        $now = Database::now();
        $id = Database::insert('ConstructionMaterial', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'name' => $name,
            'category' => $body['category'] ?? 'General',
            'unit' => $body['unit'] ?? 'Bag',
            'purchasePrice' => round((float)($body['purchasePrice'] ?? 0), 2),
            'openingStock' => $opening,
            'currentStock' => $opening,
            'lowStockAlert' => (float)($body['lowStockAlert'] ?? 5),
            'isActive' => true,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'material' => Database::fetch("SELECT * FROM `ConstructionMaterial` WHERE id = ?", [$id])], 201);
    }

    public static function recordMaterialTxn(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $materialId = trim((string)($body['materialId'] ?? ''));
        $txnType = strtoupper(trim((string)($body['txnType'] ?? 'PURCHASED')));
        $qty = (float)($body['quantity'] ?? 0);
        if ($materialId === '' || $qty <= 0) Helpers::errorResponse('Material and positive quantity required.', 400);

        $now = Database::now();
        Database::beginTransaction();
        try {
            $mat = Database::fetch("SELECT * FROM `ConstructionMaterial` WHERE id = ? AND businessId = ?", [$materialId, $bizId]);
            if (!$mat) throw new RuntimeException('Material not found.');

            $isDeduction = in_array($txnType, ['CONSUMED', 'TRANSFERRED_TO_SITE', 'RETURNED_TO_SUPPLIER'], true);
            $newStock = $isDeduction ? ((float)$mat['currentStock'] - $qty) : ((float)$mat['currentStock'] + $qty);
            if ($newStock < 0) {
                throw new RuntimeException("Insufficient central stock for {$mat['name']} (Available: {$mat['currentStock']} {$mat['unit']}).");
            }
            $unitPrice = isset($body['unitPrice']) ? (float)$body['unitPrice'] : (float)$mat['purchasePrice'];
            $totalValue = round($qty * $unitPrice, 2);

            $txnId = Database::insert('ConstructionStockTxn', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'materialId' => $materialId,
                'projectId' => !empty($body['projectId']) ? $body['projectId'] : null,
                'siteId' => !empty($body['siteId']) ? $body['siteId'] : null,
                'destinationSiteId' => !empty($body['destinationSiteId']) ? $body['destinationSiteId'] : null,
                'txnType' => $txnType,
                'quantity' => $qty,
                'unit' => $mat['unit'],
                'unitPrice' => $unitPrice,
                'totalValue' => $totalValue,
                'txnDate' => !empty($body['txnDate']) ? substr((string)$body['txnDate'], 0, 10) . ' 00:00:00.000' : $now,
                'recordedByUserId' => $session['user']['id'],
                'notes' => $body['notes'] ?? null,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            Database::updateById('ConstructionMaterial', $materialId, ['currentStock' => $newStock, 'updatedAt' => $now]);

            // Record material expense ONLY on purchase/receipt (never double-count on consumption)
            if (in_array($txnType, ['PURCHASED', 'RECEIVED'], true) && !empty($body['projectId']) && $totalValue > 0) {
                Database::insert('ConstructionExpense', [
                    'id' => Database::cuid(),
                    'businessId' => $bizId,
                    'projectId' => $body['projectId'],
                    'siteId' => !empty($body['siteId']) ? $body['siteId'] : null,
                    'category' => 'MATERIAL',
                    'description' => "Material purchased: {$mat['name']} ({$qty} {$mat['unit']})",
                    'amount' => $totalValue,
                    'expenseDate' => $now,
                    'paymentMethod' => 'CASH',
                    'createdAt' => $now,
                    'updatedAt' => $now,
                ]);
            }

            Database::commit();
            Helpers::jsonResponse(['success' => true, 'transactionId' => $txnId, 'currentStock' => $newStock], 201);
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse($e->getMessage(), 400);
        }
    }

    public static function listLabour(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT l.*, s.name AS siteName FROM `ConstructionLabour` l LEFT JOIN `ConstructionSite` s ON s.id = l.assignedSiteId WHERE l.businessId = ? AND l.isActive = 1 ORDER BY l.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'labour' => $rows]);
    }

    public static function saveLabour(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') Helpers::errorResponse('Worker or contractor name required.', 400);
        $now = Database::now();
        $id = Database::insert('ConstructionLabour', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'name' => $name,
            'phone' => $body['phone'] ?? null,
            'category' => $body['category'] ?? 'Mason',
            'workerType' => strtoupper(trim((string)($body['workerType'] ?? 'LABOUR'))),
            'wageType' => strtoupper(trim((string)($body['wageType'] ?? 'DAILY'))),
            'dailyRate' => (float)($body['dailyRate'] ?? 0),
            'monthlySalary' => (float)($body['monthlySalary'] ?? 0),
            'assignedSiteId' => !empty($body['assignedSiteId']) ? $body['assignedSiteId'] : null,
            'advanceBalance' => (float)($body['advanceBalance'] ?? 0),
            'status' => 'ACTIVE',
            'isActive' => true,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'labour' => Database::fetch("SELECT * FROM `ConstructionLabour` WHERE id = ?", [$id])], 201);
    }

    public static function listLabourAttendance(): void
    {
        $session = Auth::requireTenantAccess();
        $date = substr((string)($_GET['date'] ?? gmdate('Y-m-d')), 0, 10);
        $rows = Database::fetchAll(
            "SELECT a.*, l.name AS labourName, l.category, l.dailyRate
             FROM `ConstructionLabourAttendance` a
             LEFT JOIN `ConstructionLabour` l ON l.id = a.labourId
             WHERE a.businessId = ? AND a.attendanceDate = ? ORDER BY a.createdAt DESC",
            [$session['activeBusiness']['id'], $date]
        );
        Helpers::jsonResponse(['success' => true, 'attendance' => $rows, 'date' => $date]);
    }

    public static function markLabourAttendance(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $labourId = trim((string)($body['labourId'] ?? ''));
        if ($labourId === '') Helpers::errorResponse('labourId is required.', 400);
        $date = substr((string)($body['attendanceDate'] ?? gmdate('Y-m-d')), 0, 10);
        $status = strtoupper(trim((string)($body['status'] ?? 'PRESENT')));
        $ot = (float)($body['overtimeHours'] ?? 0);
        $worker = Database::fetch("SELECT dailyRate FROM `ConstructionLabour` WHERE id = ? AND businessId = ?", [$labourId, $bizId]);
        $rate = (float)($worker['dailyRate'] ?? 0);
        $wage = $status === 'ABSENT' ? 0.0 : ($status === 'HALF_DAY' ? $rate * 0.5 : $rate) + ($ot * ($rate / 8));
        $now = Database::now();
        $id = Database::insert('ConstructionLabourAttendance', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'labourId' => $labourId,
            'projectId' => !empty($body['projectId']) ? $body['projectId'] : null,
            'siteId' => !empty($body['siteId']) ? $body['siteId'] : null,
            'attendanceDate' => $date,
            'status' => $status,
            'overtimeHours' => $ot,
            'wageEarned' => round($wage, 2),
            'isPaid' => false,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'id' => $id, 'wageEarned' => round($wage, 2)], 201);
    }

    public static function listDpr(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT d.*, p.name AS projectName, s.name AS siteName
             FROM `ConstructionDailyReport` d
             LEFT JOIN `ConstructionProject` p ON p.id = d.projectId
             LEFT JOIN `ConstructionSite` s ON s.id = d.siteId
             WHERE d.businessId = ? ORDER BY d.reportDate DESC, d.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'reports' => $rows]);
    }

    public static function saveDpr(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $projectId = trim((string)($body['projectId'] ?? ''));
        $desc = trim((string)($body['workDescription'] ?? ''));
        if ($projectId === '' || $desc === '') Helpers::errorResponse('Project and work description required.', 400);
        $now = Database::now();
        $id = Database::insert('ConstructionDailyReport', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'projectId' => $projectId,
            'siteId' => !empty($body['siteId']) ? $body['siteId'] : null,
            'reportDate' => substr((string)($body['reportDate'] ?? gmdate('Y-m-d')), 0, 10),
            'workDescription' => $desc,
            'workCompleted' => $body['workCompleted'] ?? null,
            'labourCount' => (int)($body['labourCount'] ?? 0),
            'materialsConsumed' => $body['materialsConsumed'] ?? null,
            'equipmentUsed' => $body['equipmentUsed'] ?? null,
            'progressPercent' => min(100, max(0, (float)($body['progressPercent'] ?? 0))),
            'remarks' => $body['remarks'] ?? null,
            'submittedByUserId' => $session['user']['id'],
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'report' => Database::fetch("SELECT * FROM `ConstructionDailyReport` WHERE id = ?", [$id])], 201);
    }

    public static function listExpenses(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT e.*, p.name AS projectName, s.name AS siteName
             FROM `ConstructionExpense` e
             LEFT JOIN `ConstructionProject` p ON p.id = e.projectId
             LEFT JOIN `ConstructionSite` s ON s.id = e.siteId
             WHERE e.businessId = ? ORDER BY e.expenseDate DESC, e.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'expenses' => $rows]);
    }

    public static function saveExpense(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $projectId = trim((string)($body['projectId'] ?? ''));
        $amount = round((float)($body['amount'] ?? 0), 2);
        if ($projectId === '' || $amount <= 0) Helpers::errorResponse('Project and positive amount required.', 400);
        $now = Database::now();
        $id = Database::insert('ConstructionExpense', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'projectId' => $projectId,
            'siteId' => !empty($body['siteId']) ? $body['siteId'] : null,
            'category' => strtoupper(trim((string)($body['category'] ?? 'MISC'))),
            'description' => trim((string)($body['description'] ?? 'Site Expense')),
            'amount' => $amount,
            'expenseDate' => !empty($body['expenseDate']) ? substr((string)$body['expenseDate'], 0, 10) . ' 00:00:00.000' : $now,
            'vendorName' => $body['vendorName'] ?? null,
            'paymentMethod' => strtoupper(trim((string)($body['paymentMethod'] ?? 'CASH'))),
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'expense' => Database::fetch("SELECT * FROM `ConstructionExpense` WHERE id = ?", [$id])], 201);
    }

    public static function listMeasurements(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT m.*, p.name AS projectName FROM `ConstructionMeasurement` m LEFT JOIN `ConstructionProject` p ON p.id = m.projectId WHERE m.businessId = ? ORDER BY m.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'measurements' => $rows]);
    }

    public static function saveMeasurement(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $projectId = trim((string)($body['projectId'] ?? ''));
        $workItem = trim((string)($body['workItem'] ?? ''));
        if ($projectId === '' || $workItem === '') Helpers::errorResponse('Project and work item required.', 400);

        $l = (float)($body['lengthVal'] ?? 1);
        $w = (float)($body['widthVal'] ?? 1);
        $h = (float)($body['heightVal'] ?? 1);
        $qty = isset($body['quantity']) && (float)$body['quantity'] > 0 ? (float)$body['quantity'] : round($l * $w * $h, 3);
        $rate = round((float)($body['rate'] ?? 0), 2);
        $total = round($qty * $rate, 2);
        $now = Database::now();

        $id = Database::insert('ConstructionMeasurement', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'projectId' => $projectId,
            'siteId' => !empty($body['siteId']) ? $body['siteId'] : null,
            'sheetTitle' => $body['sheetTitle'] ?? 'Measurement Sheet',
            'workItem' => $workItem,
            'lengthVal' => $l,
            'widthVal' => $w,
            'heightVal' => $h,
            'quantity' => $qty,
            'unit' => $body['unit'] ?? 'SqFt',
            'rate' => $rate,
            'totalAmount' => $total,
            'contractorName' => $body['contractorName'] ?? null,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'measurement' => Database::fetch("SELECT * FROM `ConstructionMeasurement` WHERE id = ?", [$id])], 201);
    }

    public static function listBills(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT b.*, p.name AS projectName FROM `ConstructionBill` b LEFT JOIN `ConstructionProject` p ON p.id = b.projectId WHERE b.businessId = ? ORDER BY b.billDate DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'bills' => $rows]);
    }

    public static function saveBill(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $projectId = trim((string)($body['projectId'] ?? ''));
        if ($projectId === '') Helpers::errorResponse('Project is required.', 400);

        $gross = round((float)($body['grossAmount'] ?? 0), 2);
        $retPct = round((float)($body['retentionPercent'] ?? 0), 2);
        $retAmt = round($gross * ($retPct / 100), 2);
        $gstAmt = round((float)($body['gstAmount'] ?? 0), 2);
        $net = round($gross - $retAmt + $gstAmt, 2);
        $paid = round((float)($body['paidAmount'] ?? 0), 2);
        $bal = round(max(0.0, $net - $paid), 2);
        $status = $bal <= 0 ? 'PAID' : ($paid > 0 ? 'PARTIAL' : 'UNPAID');
        $now = Database::now();

        $count = (int)Database::fetchColumn("SELECT COUNT(*) FROM `ConstructionBill` WHERE businessId = ?", [$bizId]);
        $id = Database::insert('ConstructionBill', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'projectId' => $projectId,
            'siteId' => !empty($body['siteId']) ? $body['siteId'] : null,
            'billNumber' => sprintf('RA-%s-%04d', gmdate('Y'), $count + 1),
            'billType' => strtoupper(trim((string)($body['billType'] ?? 'RA_BILL'))),
            'billDate' => !empty($body['billDate']) ? substr((string)$body['billDate'], 0, 10) . ' 00:00:00.000' : $now,
            'grossAmount' => $gross,
            'retentionPercent' => $retPct,
            'retentionAmount' => $retAmt,
            'gstAmount' => $gstAmt,
            'netPayable' => $net,
            'paidAmount' => $paid,
            'balanceDue' => $bal,
            'status' => $status,
            'notes' => $body['notes'] ?? null,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'bill' => Database::fetch("SELECT * FROM `ConstructionBill` WHERE id = ?", [$id])], 201);
    }

    public static function reports(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $projects = Database::fetchAll("SELECT id, projectCode, name, contractAmount, status FROM `ConstructionProject` WHERE businessId = ? AND isActive = 1", [$bizId]);
        foreach ($projects as &$p) {
            $income = (float)Database::fetchColumn("SELECT COALESCE(SUM(paidAmount), 0) FROM `ConstructionBill` WHERE projectId = ? AND businessId = ?", [$p['id'], $bizId]);
            $expense = (float)Database::fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM `ConstructionExpense` WHERE projectId = ? AND businessId = ?", [$p['id'], $bizId]);
            $p['income'] = round($income, 2);
            $p['expenses'] = round($expense, 2);
            $p['profit'] = round($income - $expense, 2);
        }
        Helpers::jsonResponse(['success' => true, 'projectProfitability' => $projects]);
    }
}
