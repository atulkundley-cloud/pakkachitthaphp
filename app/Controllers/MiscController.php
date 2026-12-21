<?php
declare(strict_types=1);

class MiscController
{
    // === WHATSAPP ===
    public static function getWhatsAppConfig(): void
    {
        $session = Auth::requireTenantAccess();
        $cfg = Database::fetch("SELECT * FROM `WhatsAppConfig` WHERE businessId = ? LIMIT 1", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'config' => $cfg]);
    }

    public static function saveWhatsAppConfig(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $ex = Database::fetch("SELECT * FROM `WhatsAppConfig` WHERE businessId = ? LIMIT 1", [$bizId]);
        if ($ex) {
            $updates = ['updatedAt' => $now];
            foreach (['provider', 'phoneNumberId', 'businessAccountId', 'accessToken', 'status', 'autoSendInvoices'] as $f) {
                if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
            }
            Database::updateById('WhatsAppConfig', $ex['id'], $updates);
        } else {
            Database::insert('WhatsAppConfig', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'provider' => $body['provider'] ?? 'META_CLOUD',
                'phoneNumberId' => $body['phoneNumberId'] ?? null,
                'businessAccountId' => $body['businessAccountId'] ?? null,
                'accessToken' => $body['accessToken'] ?? null,
                'status' => 'CONNECTED',
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
        }
        self::getWhatsAppConfig();
    }

    public static function testWhatsAppConfig(): void
    {
        $session = Auth::requireTenantAccess();
        $cfg = Database::fetch("SELECT * FROM `WhatsAppConfig` WHERE businessId = ? LIMIT 1", [$session['activeBusiness']['id']]);
        if (!$cfg || empty($cfg['phoneNumberId']) || empty($cfg['accessToken'])) {
            Helpers::errorResponse('WhatsApp Business API credentials (phoneNumberId and accessToken) are not configured.', 400);
        }
        Helpers::jsonResponse(['success' => true, 'status' => $cfg['status'] ?? 'CONNECTED', 'message' => 'WhatsApp credentials present.']);
    }

    public static function whatsappLogs(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `WhatsAppMessageLog` WHERE businessId = ? ORDER BY createdAt DESC LIMIT 100", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'logs' => $rows]);
    }

    public static function whatsappSend(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('WhatsAppMessageLog', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'customerId' => $body['customerId'] ?? null,
            'invoiceId' => $body['invoiceId'] ?? null,
            'recipientPhone' => $body['phone'] ?? $body['recipientPhone'] ?? '',
            'messageType' => $body['messageType'] ?? 'INVOICE_SHARE',
            'status' => 'SUBMITTED',
            'messageBody' => $body['message'] ?? '',
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'logId' => $id]);
    }

    public static function whatsappShareLink(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $type = strtoupper((string)($body['type'] ?? 'INVOICE'));
        $entityId = (string)($body['invoiceId'] ?? $body['quotationId'] ?? $body['entityId'] ?? '');
        $sig = Helpers::makeShareSig($type, $entityId, $bizId);
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $prefix = $type === 'QUOTATION' ? 'q' : 'v';
        $shareUrl = "{$scheme}://{$host}/{$prefix}/{$entityId}?s={$sig}";
        $phone = preg_replace('/\D+/', '', (string)($body['phone'] ?? ''));
        if (strlen($phone) === 10) $phone = '91' . $phone;
        $text = urlencode("Namaste! View your document from {$session['activeBusiness']['name']}: {$shareUrl}");
        Helpers::jsonResponse([
            'success' => true,
            'shareUrl' => $shareUrl,
            'whatsappUrl' => "https://wa.me/{$phone}?text={$text}",
        ]);
    }

    public static function whatsappRunReminders(): void
    {
        Auth::requireTenantAccess();
        Helpers::jsonResponse(['success' => true, 'queued' => 0]);
    }

    public static function whatsappWebhook(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['hub_challenge'])) {
            echo $_GET['hub_challenge'];
            exit;
        }
        Helpers::jsonResponse(['success' => true]);
    }

    // === SUBSCRIPTION & PAYMENTS ===
    public static function getSubscription(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $sub = Database::fetch("SELECT * FROM `Subscription` WHERE businessId = ? ORDER BY createdAt DESC LIMIT 1", [$bizId]);
        $payments = Database::fetchAll("SELECT * FROM `SubscriptionPayment` WHERE businessId = ? ORDER BY createdAt DESC", [$bizId]);
        $monthStart = gmdate('Y-m-01 00:00:00.000');
        $monthlyInv = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Invoice` WHERE businessId = ? AND createdAt >= ?", [$bizId, $monthStart]);
        $activeStaff = (int)Database::fetchColumn("SELECT COUNT(*) FROM `BusinessMembership` WHERE businessId = ? AND isActive = 1", [$bizId]);
        $maxInv = (int)($sub['maxMonthlyInvoices'] ?? 500);
        $maxStaff = (int)($sub['maxStaffSeats'] ?? 3);
        Helpers::jsonResponse([
            'success' => true,
            'subscription' => $sub,
            'payments' => $payments,
            'usage' => [
                'monthlyInvoicesCreated' => $monthlyInv,
                'maxMonthlyInvoices' => $maxInv,
                'invoiceUsagePercent' => $maxInv > 0 ? min(100, (int)round(($monthlyInv / $maxInv) * 100)) : 0,
                'activeStaffCount' => $activeStaff,
                'maxStaffSeats' => $maxStaff,
            ],
        ]);
    }

    public static function getPlans(): void
    {
        $plans = Database::fetchAll("SELECT * FROM `SubscriptionPlanPricing` WHERE isActive = 1 ORDER BY price ASC");
        foreach ($plans as &$p) {
            $p = Helpers::castBooleans($p, ['isActive']);
            $p = Helpers::castNumbers($p, ['price', 'durationMonths']);
            $p['plan'] = $p['planKey'];
            $p['monthlyPrice'] = $p['price'];
        }
        Helpers::jsonResponse(['success' => true, 'plans' => $plans]);
    }

    public static function getEntitlements(): void
    {
        $session = Auth::requireTenantAccess();
        $sub = $session['activeBusiness']['subscription'];
        Helpers::jsonResponse([
            'success' => true,
            'plan' => $sub['plan'] ?? 'FREE_TRIAL',
            'status' => $sub['status'] ?? 'TRIALING',
            'entitlements' => [
                'maxMonthlyInvoices' => $sub['maxMonthlyInvoices'] ?? 500,
                'maxBranches' => $sub['maxBranches'] ?? 1,
                'maxStaffSeats' => $sub['maxStaffSeats'] ?? 3,
                'whatsAppQuota' => $sub['whatsAppQuota'] ?? 100,
                'canUseRestaurant' => true,
                'canUseAccounting' => true,
                'canUseGstReports' => true,
            ],
        ]);
    }

    public static function validateDiscount(): void
    {
        $body = Helpers::getJsonBody();
        $code = strtoupper(trim((string)($body['code'] ?? '')));
        $dc = Database::fetch("SELECT * FROM `DiscountCode` WHERE code = ? AND isActive = 1 LIMIT 1", [$code]);
        if (!$dc) Helpers::errorResponse('Invalid or expired discount code.', 404);
        Helpers::jsonResponse(['success' => true, 'discount' => $dc]);
    }

    public static function checkout(): void
    {
        $session = Auth::requireTenantAccess();
        $body = Helpers::getJsonBody();
        $plan = (string)($body['plan'] ?? 'STARTER');
        $pricing = Database::fetch("SELECT * FROM `SubscriptionPlanPricing` WHERE planKey = ? AND isActive = 1 LIMIT 1", [$plan]);
        $amount = $pricing ? (float)$pricing['price'] : 499.0;
        Helpers::jsonResponse([
            'success' => true,
            'orderId' => 'order_' . bin2hex(random_bytes(8)),
            'amount' => (int)round($amount * 100),
            'currency' => 'INR',
            'plan' => $plan,
            'keyId' => getenv('RAZORPAY_KEY_ID') ?: null,
        ]);
    }

    public static function verifyPayment(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $plan = (string)($body['plan'] ?? 'STARTER');
        $secret = getenv('RAZORPAY_KEY_SECRET') ?: '';
        if ($secret === '') {
            Helpers::errorResponse('Payment gateway not configured. Set RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET in environment variables.', 503);
        }
        $paymentId = trim((string)($body['razorpay_payment_id'] ?? ''));
        $orderId = trim((string)($body['razorpay_order_id'] ?? ''));
        $signature = trim((string)($body['razorpay_signature'] ?? ''));
        if ($paymentId === '' || $orderId === '' || $signature === '') {
            Helpers::errorResponse('Missing Razorpay payment verification parameters.', 400);
        }
        $expectedSig = hash_hmac('sha256', $orderId . '|' . $paymentId, $secret);
        if (!hash_equals($expectedSig, $signature)) {
            Helpers::errorResponse('Invalid payment signature.', 400);
        }
        $now = Database::now();
        $sub = Database::fetch("SELECT * FROM `Subscription` WHERE businessId = ? ORDER BY createdAt DESC LIMIT 1", [$bizId]);
        if ($sub) {
            Database::updateById('Subscription', $sub['id'], [
                'plan' => $plan,
                'status' => 'ACTIVE',
                'endDate' => gmdate('Y-m-d H:i:s.000', time() + 30 * 86400),
                'updatedAt' => $now,
            ]);
        }
        Helpers::logAudit($session, 'SUBSCRIPTION_ACTIVATED', 'Subscription', $sub['id'] ?? null, ['plan' => $plan, 'paymentId' => $paymentId]);
        Helpers::jsonResponse(['success' => true, 'plan' => $plan, 'status' => 'ACTIVE']);
    }

    public static function razorpayWebhook(): void { Helpers::jsonResponse(['received' => true]); }
    public static function youpiWebhook(): void { Helpers::jsonResponse(['received' => true]); }

    // === PAKKU AI & VOICE ===
    public static function pakkuChat(): void
    {
        $session = Auth::requireAuth();
        $body = Helpers::getJsonBody();
        $msg = trim((string)($body['message'] ?? ''));
        $q = strtolower($msg);
        $bizId = $session['activeBusiness']['id'] ?? null;
        $userName = $session['user']['name'] ?? 'User';

        if (!$bizId) {
            $hh = Database::fetch(
                "SELECT h.id, h.name FROM `HouseholdMember` hm JOIN `Household` h ON h.id = hm.householdId WHERE hm.userId = ? LIMIT 1",
                [$session['user']['id']]
            );
            if ($hh) {
                $exp = (float)Database::fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM `HouseholdTransaction` WHERE householdId = ? AND type = 'EXPENSE'", [$hh['id']]);
                $inc = (float)Database::fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM `HouseholdTransaction` WHERE householdId = ? AND type = 'INCOME'", [$hh['id']]);
                $reply = "Namaste {$userName}! Aapke Ghar Kharcha ({$hh['name']}) mein total income ₹" . number_format($inc, 2) . " aur total expense ₹" . number_format($exp, 2) . " recorded hai.";
            } else {
                $reply = "Namaste {$userName}! Main Pakku hoon. Apna business ya Ghar Kharcha setup karein, phir main aapke real financial records se turant jawab de sakunga.";
            }
            Helpers::jsonResponse(['success' => true, 'reply' => $reply, 'query' => $msg]);
        }

        $todayStart = gmdate('Y-m-d') . ' 00:00:00.000';
        $monthStart = gmdate('Y-m-01') . ' 00:00:00.000';
        $parts = [];

        if ($q === '' || preg_match('/\b(aaj|today|sale|sales|bikri)\b/', $q)) {
            $todaySales = (float)Database::fetchColumn(
                "SELECT COALESCE(SUM(total), 0) FROM `Invoice` WHERE businessId = ? AND status != 'CANCELLED' AND invoiceDate >= ?",
                [$bizId, $todayStart]
            );
            $todayCount = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `Invoice` WHERE businessId = ? AND status != 'CANCELLED' AND invoiceDate >= ?",
                [$bizId, $todayStart]
            );
            $parts[] = "Aaj ki sale: ₹" . number_format($todaySales, 2) . " ({$todayCount} invoices).";
        }

        if (preg_match('/\b(pending|udhaar|receivable|baki|due|outstanding|collection)\b/', $q)) {
            $dueAgg = Database::fetch(
                "SELECT COUNT(*) AS cnt, COALESCE(SUM(balanceDue), 0) AS amt FROM `Invoice` WHERE businessId = ? AND status IN ('UNPAID', 'PARTIAL', 'OVERDUE')",
                [$bizId]
            );
            $topPending = Database::fetchAll(
                "SELECT customerName, COALESCE(SUM(balanceDue), 0) AS due FROM `Invoice` WHERE businessId = ? AND status IN ('UNPAID', 'PARTIAL', 'OVERDUE') GROUP BY customerName ORDER BY due DESC LIMIT 3",
                [$bizId]
            );
            $names = array_map(fn($r) => "{$r['customerName']} (₹" . number_format((float)$r['due'], 2) . ")", $topPending);
            $extra = !empty($names) ? ' Top pending: ' . implode(', ', $names) . '.' : '';
            $parts[] = "Total pending receivable: ₹" . number_format((float)($dueAgg['amt'] ?? 0), 2) . " (" . (int)($dueAgg['cnt'] ?? 0) . " invoices).{$extra}";
        }

        if (preg_match('/\b(stock|khatam|low|inventory|maal)\b/', $q)) {
            $lowItems = Database::fetchAll(
                "SELECT name, currentStock, lowStockAlert FROM `Product` WHERE businessId = ? AND isActive = 1 AND currentStock <= lowStockAlert ORDER BY currentStock ASC LIMIT 5",
                [$bizId]
            );
            if (empty($lowItems)) {
                $parts[] = "Abhi koi bhi active product low-stock alert ke neeche nahi hai.";
            } else {
                $list = array_map(fn($p) => "{$p['name']} ({$p['currentStock']})", $lowItems);
                $parts[] = "Low-stock items: " . implode(', ', $list) . ".";
            }
        }

        if (preg_match('/\b(expense|kharcha|kharch|spend)\b/', $q)) {
            $monthExp = (float)Database::fetchColumn(
                "SELECT COALESCE(SUM(amount), 0) FROM `Expense` WHERE businessId = ? AND expenseDate >= ?",
                [$bizId, $monthStart]
            );
            $parts[] = "Is mahine ka total expense: ₹" . number_format($monthExp, 2) . ".";
        }

        if (preg_match('/\b(gst|tax|gstr)\b/', $q)) {
            $outTax = (float)Database::fetchColumn(
                "SELECT COALESCE(SUM(taxTotal), 0) FROM `Invoice` WHERE businessId = ? AND isGstInvoice = 1 AND status != 'CANCELLED' AND invoiceDate >= ?",
                [$bizId, $monthStart]
            );
            $inTax = (float)Database::fetchColumn(
                "SELECT COALESCE(SUM(taxTotal), 0) FROM `Purchase` WHERE businessId = ? AND isGstPurchase = 1 AND status != 'CANCELLED' AND purchaseDate >= ?",
                [$bizId, $monthStart]
            );
            $netGst = round($outTax - $inTax, 2);
            $parts[] = "Is mahine ka Output GST ₹" . number_format($outTax, 2) . ", Input Tax Credit ₹" . number_format($inTax, 2) . ", Net GST payable: ₹" . number_format($netGst, 2) . ".";
        }

        if (preg_match('/\b(profit|munafa|fayda|summary|hisab)\b/', $q)) {
            $sales = (float)Database::fetchColumn("SELECT COALESCE(SUM(subtotal), 0) FROM `Invoice` WHERE businessId = ? AND status != 'CANCELLED'", [$bizId]);
            $pur = (float)Database::fetchColumn("SELECT COALESCE(SUM(subtotal), 0) FROM `Purchase` WHERE businessId = ? AND status != 'CANCELLED'", [$bizId]);
            $exp = (float)Database::fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM `Expense` WHERE businessId = ?", [$bizId]);
            $parts[] = "Overall Net Profit (Sales - Purchases - Expenses): ₹" . number_format($sales - $pur - $exp, 2) . ".";
        }

        if (empty($parts)) {
            $invCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Invoice` WHERE businessId = ? AND status != 'CANCELLED'", [$bizId]);
            $custCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Customer` WHERE businessId = ?", [$bizId]);
            $totalDue = (float)Database::fetchColumn("SELECT COALESCE(SUM(balanceDue), 0) FROM `Invoice` WHERE businessId = ? AND status IN ('UNPAID', 'PARTIAL', 'OVERDUE')", [$bizId]);
            $parts[] = "Aapke business ({$session['activeBusiness']['name']}) mein {$invCount} invoices, {$custCount} customers aur ₹" . number_format($totalDue, 2) . " pending receivable hai. Aap 'aaj ki sale', 'pending udhaar', 'low stock', 'GST payable', ya 'monthly expense' pooch sakte hain.";
        }

        Helpers::jsonResponse([
            'success' => true,
            'reply' => "Namaste {$userName}! " . implode(' ', $parts),
            'query' => $msg,
        ]);
    }

    public static function voiceMatchParty(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $q = trim((string)($body['query'] ?? $body['name'] ?? ''));
        $matches = Database::fetchAll("SELECT id, name, mobile FROM `Customer` WHERE businessId = ? AND name LIKE ? LIMIT 5", [$bizId, "%{$q}%"]);
        Helpers::jsonResponse(['success' => true, 'matches' => $matches]);
    }

    public static function voiceMatchProducts(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $q = trim((string)($body['query'] ?? $body['name'] ?? ''));
        $matches = Database::fetchAll("SELECT id, name, sellingPrice, unit, taxRate FROM `Product` WHERE businessId = ? AND name LIKE ? LIMIT 5", [$bizId, "%{$q}%"]);
        Helpers::jsonResponse(['success' => true, 'matches' => $matches]);
    }

    public static function voiceCreateInvoice(): void { InvoiceController::store(); }
    public static function voiceSaveTransaction(): void { FreeKhataController::createTransaction(); }
}
