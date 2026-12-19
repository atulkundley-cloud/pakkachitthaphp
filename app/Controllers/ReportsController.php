<?php
declare(strict_types=1);

class ReportsController
{
    public static function summary(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];

        $invAgg = Database::fetch(
            "SELECT COUNT(*) AS count,
                    COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN total ELSE 0 END), 0) AS totalSales,
                    COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN paidAmount ELSE 0 END), 0) AS totalCollected,
                    COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN balanceDue ELSE 0 END), 0) AS totalReceivable,
                    COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN taxTotal ELSE 0 END), 0) AS outputTax
             FROM `Invoice` WHERE businessId = ?",
            [$bizId]
        );
        $purAgg = Database::fetch(
            "SELECT COUNT(*) AS count,
                    COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN total ELSE 0 END), 0) AS totalPurchases,
                    COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN balanceDue ELSE 0 END), 0) AS totalPayable,
                    COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN taxTotal ELSE 0 END), 0) AS inputTax
             FROM `Purchase` WHERE businessId = ?",
            [$bizId]
        );
        $expTotal = (float)Database::fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM `Expense` WHERE businessId = ?", [$bizId]);
        $prodCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Product` WHERE businessId = ? AND isActive = 1", [$bizId]);
        $lowStock = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Product` WHERE businessId = ? AND isActive = 1 AND currentStock <= lowStockAlert", [$bizId]);
        $custCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Customer` WHERE businessId = ?", [$bizId]);

        $totalSales = (float)($invAgg['totalSales'] ?? 0);
        $totalCollected = (float)($invAgg['totalCollected'] ?? 0);
        $totalReceivable = (float)($invAgg['totalReceivable'] ?? 0);
        $totalPurchases = (float)($purAgg['totalPurchases'] ?? 0);

        $todayStr = gmdate('Y-m-d');
        $todaysSales = (float)Database::fetchColumn(
            "SELECT COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN total ELSE 0 END), 0) FROM `Invoice` WHERE businessId = ? AND invoiceDate >= ?",
            [$bizId, $todayStr . ' 00:00:00.000']
        );
        $pendingAgg = Database::fetch(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(balanceDue), 0) AS amt FROM `Invoice` WHERE businessId = ? AND status IN ('UNPAID', 'PARTIAL', 'OVERDUE')",
            [$bizId]
        );
        $overdueAmt = (float)Database::fetchColumn(
            "SELECT COALESCE(SUM(balanceDue), 0) FROM `Invoice` WHERE businessId = ? AND status IN ('UNPAID', 'PARTIAL', 'OVERDUE') AND dueDate < ?",
            [$bizId, $todayStr . ' 00:00:00.000']
        );

        $trendDays = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = gmdate('Y-m-d', strtotime("-{$i} days"));
            $dLabel = gmdate('d M', strtotime("-{$i} days"));
            $dSales = (float)Database::fetchColumn(
                "SELECT COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN total ELSE 0 END), 0) FROM `Invoice` WHERE businessId = ? AND invoiceDate >= ? AND invoiceDate <= ?",
                [$bizId, $d . ' 00:00:00.000', $d . ' 23:59:59.999']
            );
            $dColl = (float)Database::fetchColumn(
                "SELECT COALESCE(SUM(amount), 0) FROM `Payment` WHERE businessId = ? AND paymentDate >= ? AND paymentDate <= ?",
                [$bizId, $d . ' 00:00:00.000', $d . ' 23:59:59.999']
            );
            $trendDays[] = ['date' => $d, 'label' => $dLabel, 'sales' => round($dSales, 2), 'collections' => round($dColl, 2)];
        }

        $monthlyTrend = [];
        for ($m = 5; $m >= 0; $m--) {
            $ts = strtotime("-{$m} months");
            $ym = gmdate('Y-m', $ts);
            $mLabel = gmdate('M Y', $ts);
            $mStart = $ym . '-01 00:00:00.000';
            $mEnd = gmdate('Y-m-t', strtotime($ym . '-01')) . ' 23:59:59.999';
            $mSales = (float)Database::fetchColumn(
                "SELECT COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN total ELSE 0 END), 0) FROM `Invoice` WHERE businessId = ? AND invoiceDate >= ? AND invoiceDate <= ?",
                [$bizId, $mStart, $mEnd]
            );
            $mColl = (float)Database::fetchColumn(
                "SELECT COALESCE(SUM(amount), 0) FROM `Payment` WHERE businessId = ? AND paymentDate >= ? AND paymentDate <= ?",
                [$bizId, $mStart, $mEnd]
            );
            $monthlyTrend[] = ['month' => $ym, 'label' => $mLabel, 'sales' => round($mSales, 2), 'collections' => round($mColl, 2)];
        }

        Helpers::jsonResponse([
            'success' => true,
            'summary' => [
                'totalSales' => round($totalSales, 2),
                'totalSalesTurnover' => round($totalSales, 2),
                'todaysSales' => round($todaysSales, 2),
                'totalCollected' => round($totalCollected, 2),
                'totalPaidCollections' => round($totalCollected, 2),
                'totalReceivable' => round($totalReceivable, 2),
                'totalUdhaarDue' => round($totalReceivable, 2),
                'pendingInvoicesCount' => (int)($pendingAgg['cnt'] ?? 0),
                'pendingInvoicesAmount' => round((float)($pendingAgg['amt'] ?? 0), 2),
                'overdueAmount' => round($overdueAmt, 2),
                'totalPurchases' => round($totalPurchases, 2),
                'totalPayable' => round((float)($purAgg['totalPayable'] ?? 0), 2),
                'totalExpenses' => round($expTotal, 2),
                'netProfit' => round($totalSales - $totalPurchases - $expTotal, 2),
                'outputTax' => round((float)($invAgg['outputTax'] ?? 0), 2),
                'inputTax' => round((float)($purAgg['inputTax'] ?? 0), 2),
                'invoiceCount' => (int)($invAgg['count'] ?? 0),
                'purchaseCount' => (int)($purAgg['count'] ?? 0),
                'productCount' => $prodCount,
                'lowStockCount' => $lowStock,
                'customerCount' => $custCount,
                'trendDays' => $trendDays,
                'monthlyTrend' => $monthlyTrend,
            ],
        ]);
    }

    public static function accountsOverview(): void
    {
        self::summary();
    }

    public static function salesRegister(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT * FROM `Invoice` WHERE businessId = ? AND status != 'CANCELLED' ORDER BY invoiceDate DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'entries' => $rows, 'invoices' => $rows]);
    }

    public static function purchaseRegister(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT * FROM `Purchase` WHERE businessId = ? AND status != 'CANCELLED' ORDER BY purchaseDate DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'entries' => $rows, 'purchases' => $rows]);
    }

    public static function financialRegisters(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $sales = Database::fetchAll("SELECT * FROM `Invoice` WHERE businessId = ? ORDER BY invoiceDate DESC LIMIT 100", [$bizId]);
        $purchases = Database::fetchAll("SELECT * FROM `Purchase` WHERE businessId = ? ORDER BY purchaseDate DESC LIMIT 100", [$bizId]);
        $expenses = Database::fetchAll("SELECT * FROM `Expense` WHERE businessId = ? ORDER BY expenseDate DESC LIMIT 100", [$bizId]);
        Helpers::jsonResponse(['success' => true, 'sales' => $sales, 'purchases' => $purchases, 'expenses' => $expenses]);
    }

    public static function gstr1(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $invoices = Database::fetchAll(
            "SELECT * FROM `Invoice` WHERE businessId = ? AND isGstInvoice = 1 AND status != 'CANCELLED' ORDER BY invoiceDate DESC",
            [$bizId]
        );
        $b2b = []; $b2c = [];
        foreach ($invoices as $inv) {
            if (!empty($inv['customerGstin'])) $b2b[] = $inv;
            else $b2c[] = $inv;
        }
        Helpers::jsonResponse(['success' => true, 'b2b' => $b2b, 'b2c' => $b2c, 'invoices' => $invoices]);
    }

    public static function gstr2b(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $imports = Database::fetchAll("SELECT * FROM `Gstr2bImport` WHERE businessId = ? ORDER BY createdAt DESC", [$bizId]);
        $entries = Database::fetchAll("SELECT * FROM `Gstr2bEntry` WHERE businessId = ? ORDER BY createdAt DESC LIMIT 200", [$bizId]);
        Helpers::jsonResponse(['success' => true, 'imports' => $imports, 'entries' => $entries]);
    }

    public static function importGstr2b(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $impId = Database::insert('Gstr2bImport', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'period' => $body['period'] ?? gmdate('mY'),
            'fileName' => $body['fileName'] ?? 'gstr2b.json',
            'totalEntries' => count($body['entries'] ?? []),
            'matchedCount' => 0,
            'mismatchCount' => 0,
            'createdAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'importId' => $impId], 201);
    }

    public static function gstr3b(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $out = Database::fetch(
            "SELECT COALESCE(SUM(subtotal), 0) AS taxable, COALESCE(SUM(cgstTotal), 0) AS cgst, COALESCE(SUM(sgstTotal), 0) AS sgst, COALESCE(SUM(igstTotal), 0) AS igst
             FROM `Invoice` WHERE businessId = ? AND isGstInvoice = 1 AND status != 'CANCELLED'",
            [$bizId]
        );
        $in = Database::fetch(
            "SELECT COALESCE(SUM(cgstTotal), 0) AS cgst, COALESCE(SUM(sgstTotal), 0) AS sgst, COALESCE(SUM(igstTotal), 0) AS igst
             FROM `Purchase` WHERE businessId = ? AND isGstPurchase = 1 AND status != 'CANCELLED'",
            [$bizId]
        );
        Helpers::jsonResponse([
            'success' => true,
            'outwardSupplies' => $out,
            'eligibleItc' => $in,
            'netPayable' => [
                'cgst' => max(0, (float)$out['cgst'] - (float)$in['cgst']),
                'sgst' => max(0, (float)$out['sgst'] - (float)$in['sgst']),
                'igst' => max(0, (float)$out['igst'] - (float)$in['igst']),
            ],
        ]);
    }

    public static function eCompliance(): void
    {
        Auth::requireTenantAccess();
        Helpers::jsonResponse(['success' => true, 'eInvoices' => [], 'eWayBills' => []]);
    }

    public static function tdsTcs(): void
    {
        Auth::requireTenantAccess();
        Helpers::jsonResponse(['success' => true, 'tdsEntries' => [], 'tcsEntries' => []]);
    }
}
