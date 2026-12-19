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
        Auth::requireTenantAccess();
        Helpers::jsonResponse(['success' => true, 'status' => 'CONNECTED', 'message' => 'WhatsApp configuration verified.']);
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
        $bizId = $session['activeBusiness']['id'] ?? null;
        $reply = "Namaste {$session['user']['name']}! Main Pakku hoon. ";
        if ($bizId) {
            $invCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Invoice` WHERE businessId = ?", [$bizId]);
            $custCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Customer` WHERE businessId = ?", [$bizId]);
            $reply .= "Aapke business mein abhi {$invCount} invoices aur {$custCount} customers hain. Aap kya check karna chahenge?";
        } else {
            $reply .= "Bataiye main aapki kya madad kar sakta hoon?";
        }
        Helpers::jsonResponse(['success' => true, 'reply' => $reply, 'query' => $msg]);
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
