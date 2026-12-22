<?php
declare(strict_types=1);

foreach (glob(__DIR__ . '/Controllers/*.php') ?: [] as $ctrlFile) {
    require_once $ctrlFile;
}

class Router
{
    public static function dispatch(string $method, string $path): never
    {
        $path = '/' . trim($path, '/');

        // Health / Ping
        if ($path === '/api/health') {
            $hasUrl = (bool)(getenv('DATABASE_URL') ?: ($_ENV['DATABASE_URL'] ?? $_SERVER['DATABASE_URL'] ?? getenv('POSTGRES_URL') ?: ($_ENV['POSTGRES_URL'] ?? $_SERVER['POSTGRES_URL'] ?? '')));
            $hasHost = (bool)(getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? $_SERVER['DB_HOST'] ?? ''));
            Helpers::jsonResponse([
                'ok' => true,
                'backend' => 'php-8.5',
                'db' => Database::getDriver(),
                'hasDatabaseUrl' => $hasUrl,
                'hasDbHost' => $hasHost,
            ]);
        }

        $routes = self::getRoutes();
        foreach ($routes as [$routeMethod, $pattern, $handler]) {
            if ($routeMethod !== '*' && $routeMethod !== $method) {
                continue;
            }
            $regex = '#^' . preg_replace('#\{([a-zA-Z0-9_]+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
            if (preg_match($regex, $path, $matches)) {
                $params = array_filter($matches, fn($k) => is_string($k), ARRAY_FILTER_USE_KEY);
                $handler($params);
                exit;
            }
        }

        Helpers::errorResponse("API route not found: {$method} {$path}", 404);
    }

    private static function getRoutes(): array
    {
        return [
            // === AUTH & DEMO ===
            ['POST', '/api/auth/login', fn() => AuthController::login()],
            ['POST', '/api/auth/logout', fn() => AuthController::logout()],
            ['GET',  '/api/auth/me', fn() => AuthController::me()],
            ['POST', '/api/auth/register', fn() => AuthController::register()],
            ['POST', '/api/auth/register-khata', fn() => AuthController::registerKhata()],
            ['POST', '/api/auth/register-household', fn() => AuthController::registerHousehold()],
            ['POST', '/api/auth/complete-profile', fn() => AuthController::completeProfile()],
            ['GET',  '/api/auth/pin', fn() => AuthController::pinStatus()],
            ['POST', '/api/auth/pin', fn() => AuthController::pinAction()],
            ['GET',  '/api/auth/google/config', fn() => AuthController::googleConfig()],
            ['GET',  '/api/auth/google', fn() => AuthController::googleStart()],
            ['GET',  '/api/auth/callback/google', fn() => AuthController::googleCallback()],
            ['POST', '/api/auth/mobile-callback', fn() => AuthController::mobileCallback()],
            ['POST', '/api/demo/enter', fn() => AuthController::demoEnter()],
            ['POST', '/api/demo/select-category', fn() => AuthController::demoSelectCategory()],
            ['POST', '/api/demo/exit', fn() => AuthController::demoExit()],
            ['POST', '/api/demo/reset', fn() => AuthController::demoReset()],
            ['POST', '/api/user/locale', fn() => AuthController::updateLocale()],
            ['GET',  '/api/user/payment-details', fn() => AuthController::getPaymentDetails()],
            ['PUT',  '/api/user/payment-details', fn() => AuthController::updatePaymentDetails()],
            ['PATCH','/api/user/payment-details', fn() => AuthController::updatePaymentDetails()],

            // === WORKSPACE & SETTINGS & STAFF & BRANCHES ===
            ['GET',  '/api/workspace/summary', fn() => BusinessController::workspaceSummary()],
            ['GET',  '/api/settings', fn() => BusinessController::getSettings()],
            ['PUT',  '/api/settings', fn() => BusinessController::updateSettings()],
            ['PATCH','/api/settings', fn() => BusinessController::updateSettings()],
            ['POST', '/api/settings/logo', fn() => BusinessController::uploadLogo()],
            ['GET',  '/api/branches', fn() => BusinessController::listBranches()],
            ['POST', '/api/branches', fn() => BusinessController::createBranch()],
            ['PUT',  '/api/branches', fn() => BusinessController::updateBranch()],
            ['GET',  '/api/staff', fn() => BusinessController::listStaff()],
            ['POST', '/api/staff', fn() => BusinessController::inviteStaff()],
            ['PATCH','/api/staff', fn() => BusinessController::updateStaff()],
            ['DELETE','/api/staff', fn() => BusinessController::removeStaff()],
            ['GET',  '/api/gstin/lookup', fn() => BusinessController::gstinLookup()],
            ['GET',  '/api/party/check-duplicate-phone', fn() => BusinessController::checkDuplicatePhone()],

            // === CUSTOMERS ===
            ['GET',  '/api/customers', fn() => CustomerController::index()],
            ['POST', '/api/customers', fn() => CustomerController::store()],
            ['GET',  '/api/customers/{id}', fn($p) => CustomerController::show($p['id'])],
            ['PUT',  '/api/customers/{id}', fn($p) => CustomerController::update($p['id'])],
            ['PATCH','/api/customers/{id}', fn($p) => CustomerController::update($p['id'])],
            ['DELETE','/api/customers/{id}', fn($p) => CustomerController::destroy($p['id'])],
            ['POST', '/api/customers/{id}/reminder', fn($p) => CustomerController::sendReminder($p['id'])],

            // === INVOICES & PUBLIC INVOICE ===
            ['GET',  '/api/invoices', fn() => InvoiceController::index()],
            ['POST', '/api/invoices', fn() => InvoiceController::store()],
            ['GET',  '/api/invoices/next-number', fn() => InvoiceController::nextNumber()],
            ['GET',  '/api/invoices/{id}', fn($p) => InvoiceController::show($p['id'])],
            ['PUT',  '/api/invoices/{id}', fn($p) => InvoiceController::update($p['id'])],
            ['PATCH','/api/invoices/{id}', fn($p) => InvoiceController::update($p['id'])],
            ['DELETE','/api/invoices/{id}', fn($p) => InvoiceController::destroy($p['id'])],
            ['POST', '/api/invoices/{id}/payments', fn($p) => InvoiceController::recordPayment($p['id'])],
            ['POST', '/api/invoices/{id}/void', fn($p) => InvoiceController::voidInvoice($p['id'])],
            ['GET',  '/api/public/invoice/{id}', fn($p) => InvoiceController::publicShow($p['id'])],

            // === INVENTORY / PRODUCTS ===
            ['GET',  '/api/inventory', fn() => InventoryController::index()],
            ['POST', '/api/inventory', fn() => InventoryController::store()],
            ['POST', '/api/inventory/import-csv', fn() => InventoryController::importCsv()],
            ['POST', '/api/inventory/upload-image', fn() => InventoryController::uploadImage()],
            ['GET',  '/api/inventory/{id}', fn($p) => InventoryController::show($p['id'])],
            ['PUT',  '/api/inventory/{id}', fn($p) => InventoryController::update($p['id'])],
            ['PATCH','/api/inventory/{id}', fn($p) => InventoryController::update($p['id'])],
            ['DELETE','/api/inventory/{id}', fn($p) => InventoryController::destroy($p['id'])],
            ['POST', '/api/inventory/{id}/adjust', fn($p) => InventoryController::adjust($p['id'])],

            // === SUPPLIERS & PURCHASES & QUOTATIONS & EXPENSES ===
            ['GET',  '/api/suppliers', fn() => PurchaseController::listSuppliers()],
            ['POST', '/api/suppliers', fn() => PurchaseController::createSupplier()],
            ['GET',  '/api/suppliers/{id}', fn($p) => PurchaseController::showSupplier($p['id'])],
            ['PUT',  '/api/suppliers/{id}', fn($p) => PurchaseController::updateSupplier($p['id'])],
            ['PATCH','/api/suppliers/{id}', fn($p) => PurchaseController::updateSupplier($p['id'])],
            ['DELETE','/api/suppliers/{id}', fn($p) => PurchaseController::deleteSupplier($p['id'])],

            ['GET',  '/api/purchases', fn() => PurchaseController::listPurchases()],
            ['POST', '/api/purchases', fn() => PurchaseController::createPurchase()],
            ['POST', '/api/purchases/scan', fn() => PurchaseController::scanPurchase()],
            ['POST', '/api/purchases/scan/import', fn() => PurchaseController::importScannedPurchase()],
            ['GET',  '/api/purchases/{id}', fn($p) => PurchaseController::showPurchase($p['id'])],
            ['PUT',  '/api/purchases/{id}', fn($p) => PurchaseController::updatePurchase($p['id'])],
            ['DELETE','/api/purchases/{id}', fn($p) => PurchaseController::deletePurchase($p['id'])],
            ['POST', '/api/purchases/{id}/payments', fn($p) => PurchaseController::recordPayment($p['id'])],
            ['POST', '/api/purchases/{id}/receive', fn($p) => PurchaseController::receivePurchase($p['id'])],
            ['POST', '/api/purchases/{id}/void', fn($p) => PurchaseController::voidPurchase($p['id'])],

            ['GET',  '/api/quotations', fn() => PurchaseController::listQuotations()],
            ['POST', '/api/quotations', fn() => PurchaseController::createQuotation()],
            ['GET',  '/api/quotations/{id}', fn($p) => PurchaseController::showQuotation($p['id'])],
            ['PUT',  '/api/quotations/{id}', fn($p) => PurchaseController::updateQuotation($p['id'])],
            ['DELETE','/api/quotations/{id}', fn($p) => PurchaseController::deleteQuotation($p['id'])],
            ['POST', '/api/quotations/{id}/convert', fn($p) => PurchaseController::convertQuotation($p['id'])],
            ['GET',  '/api/public/quotation/{id}', fn($p) => PurchaseController::publicShowQuotation($p['id'])],

            ['GET',  '/api/expenses', fn() => PurchaseController::listExpenses()],
            ['POST', '/api/expenses', fn() => PurchaseController::createExpense()],
            ['DELETE','/api/expenses', fn() => PurchaseController::deleteExpense()],

            // === FREE KHATA ===
            ['GET',  '/api/free-khata/dashboard', fn() => FreeKhataController::dashboard()],
            ['GET',  '/api/free-khata/contacts', fn() => FreeKhataController::listContacts()],
            ['POST', '/api/free-khata/contacts', fn() => FreeKhataController::createContact()],
            ['GET',  '/api/free-khata/contacts/{id}', fn($p) => FreeKhataController::showContact($p['id'])],
            ['PUT',  '/api/free-khata/contacts/{id}', fn($p) => FreeKhataController::updateContact($p['id'])],
            ['PATCH','/api/free-khata/contacts/{id}', fn($p) => FreeKhataController::updateContact($p['id'])],
            ['DELETE','/api/free-khata/contacts/{id}', fn($p) => FreeKhataController::deleteContact($p['id'])],
            ['GET',  '/api/free-khata/transactions', fn() => FreeKhataController::listTransactions()],
            ['POST', '/api/free-khata/transactions', fn() => FreeKhataController::createTransaction()],
            ['PUT',  '/api/free-khata/transactions/{id}', fn($p) => FreeKhataController::updateTransaction($p['id'])],
            ['DELETE','/api/free-khata/transactions/{id}', fn($p) => FreeKhataController::deleteTransaction($p['id'])],
            ['POST', '/api/free-khata/repayments', fn() => FreeKhataController::createRepayment()],
            ['POST', '/api/free-khata/reminder', fn() => FreeKhataController::sendReminder()],
            ['GET',  '/api/free-khata/reports', fn() => FreeKhataController::reports()],
            ['GET',  '/api/free-khata/reports/export', fn() => FreeKhataController::exportReport()],

            // === GHAR KHARCHA (HOUSEHOLD) ===
            ['GET',  '/api/household', fn() => HouseholdController::getHousehold()],
            ['POST', '/api/household', fn() => HouseholdController::setupHousehold()],
            ['PUT',  '/api/household', fn() => HouseholdController::updateHousehold()],
            ['GET',  '/api/household/dashboard', fn() => HouseholdController::dashboard()],
            ['GET',  '/api/household/categories', fn() => HouseholdController::listCategories()],
            ['POST', '/api/household/categories', fn() => HouseholdController::createCategory()],
            ['PUT',  '/api/household/categories/{id}', fn($p) => HouseholdController::updateCategory($p['id'])],
            ['DELETE','/api/household/categories/{id}', fn($p) => HouseholdController::deleteCategory($p['id'])],
            ['GET',  '/api/household/transactions', fn() => HouseholdController::listTransactions()],
            ['POST', '/api/household/transactions', fn() => HouseholdController::createTransaction()],
            ['PUT',  '/api/household/transactions/{id}', fn($p) => HouseholdController::updateTransaction($p['id'])],
            ['DELETE','/api/household/transactions/{id}', fn($p) => HouseholdController::deleteTransaction($p['id'])],
            ['GET',  '/api/household/budget', fn() => HouseholdController::getBudget()],
            ['POST', '/api/household/budget', fn() => HouseholdController::saveBudget()],
            ['PUT',  '/api/household/budget', fn() => HouseholdController::saveBudget()],
            ['GET',  '/api/household/members', fn() => HouseholdController::listMembers()],
            ['POST', '/api/household/members', fn() => HouseholdController::updateMember()],
            ['DELETE','/api/household/members', fn() => HouseholdController::removeMember()],
            ['GET',  '/api/household/invitations', fn() => HouseholdController::listInvitations()],
            ['POST', '/api/household/invitations', fn() => HouseholdController::createInvitation()],
            ['GET',  '/api/household/invitations/validate', fn() => HouseholdController::validateInvitation()],
            ['POST', '/api/household/invitations/accept', fn() => HouseholdController::acceptInvitation()],
            ['GET',  '/api/household/balances', fn() => HouseholdController::balances()],
            ['GET',  '/api/household/settlements', fn() => HouseholdController::listSettlements()],
            ['POST', '/api/household/settlements', fn() => HouseholdController::createSettlement()],
            ['PUT',  '/api/household/settlements/{id}', fn($p) => HouseholdController::updateSettlement($p['id'])],
            ['DELETE','/api/household/settlements/{id}', fn($p) => HouseholdController::deleteSettlement($p['id'])],
            ['GET',  '/api/household/reports', fn() => HouseholdController::reports()],
            ['GET',  '/api/household/export', fn() => HouseholdController::exportCsv()],

            // === REPORTS & GST ===
            ['GET',  '/api/reports/summary', fn() => ReportsController::summary()],
            ['GET',  '/api/reports/accounts-overview', fn() => ReportsController::accountsOverview()],
            ['GET',  '/api/reports/financial-registers', fn() => ReportsController::financialRegisters()],
            ['GET',  '/api/reports/sales-register', fn() => ReportsController::salesRegister()],
            ['GET',  '/api/reports/purchase-register', fn() => ReportsController::purchaseRegister()],
            ['GET',  '/api/reports/gstr1', fn() => ReportsController::gstr1()],
            ['GET',  '/api/reports/gstr2b', fn() => ReportsController::gstr2b()],
            ['GET',  '/api/reports/gstr3b', fn() => ReportsController::gstr3b()],
            ['GET',  '/api/gst/gstr1', fn() => ReportsController::gstr1()],
            ['GET',  '/api/gst/gstr2b', fn() => ReportsController::gstr2b()],
            ['POST', '/api/gst/gstr2b', fn() => ReportsController::importGstr2b()],
            ['GET',  '/api/gst/gstr3b', fn() => ReportsController::gstr3b()],
            ['GET',  '/api/gst/registers', fn() => ReportsController::financialRegisters()],
            ['GET',  '/api/gst/e-compliance', fn() => ReportsController::eCompliance()],
            ['GET',  '/api/gst/tds-tcs', fn() => ReportsController::tdsTcs()],

            // === ACCOUNTANT & ACCOUNTING ERP ===
            ['GET',  '/api/accountant/dashboard', fn() => AccountingController::accountantDashboard()],
            ['GET',  '/api/accountant/businesses', fn() => AccountingController::accountantBusinesses()],
            ['POST', '/api/accountant/switch-business', fn() => AccountingController::switchBusiness()],
            ['GET',  '/api/accountant/invitations', fn() => AccountingController::listInvitations()],
            ['POST', '/api/accountant/invitations', fn() => AccountingController::createInvitation()],
            ['POST', '/api/accountant/invitations/accept', fn() => AccountingController::acceptInvitation()],
            ['DELETE','/api/accountant/access/{userId}', fn($p) => AccountingController::revokeAccess($p['userId'])],
            ['GET',  '/api/accounting/groups', fn() => AccountingController::groups()],
            ['GET',  '/api/accounting/ledgers', fn() => AccountingController::listLedgers()],
            ['POST', '/api/accounting/ledgers', fn() => AccountingController::createLedger()],
            ['GET',  '/api/accounting/ledger-statement/{ledgerId}', fn($p) => AccountingController::ledgerStatement($p['ledgerId'])],
            ['GET',  '/api/accounting/vouchers', fn() => AccountingController::listVouchers()],
            ['POST', '/api/accounting/vouchers', fn() => AccountingController::createVoucher()],
            ['GET',  '/api/accounting/vouchers/{id}', fn($p) => AccountingController::showVoucher($p['id'])],
            ['DELETE','/api/accounting/vouchers/{id}', fn($p) => AccountingController::deleteVoucher($p['id'])],
            ['GET',  '/api/accounting/day-book', fn() => AccountingController::dayBook()],
            ['GET',  '/api/accounting/trial-balance', fn() => AccountingController::trialBalance()],
            ['GET',  '/api/accounting/profit-loss', fn() => AccountingController::profitLoss()],
            ['GET',  '/api/accounting/balance-sheet', fn() => AccountingController::balanceSheet()],
            ['GET',  '/api/accounting/cash-flow', fn() => AccountingController::cashFlow()],
            ['GET',  '/api/accounting/party-ageing', fn() => AccountingController::partyAgeing()],
            ['GET',  '/api/accounting/fiscal-years', fn() => AccountingController::fiscalYears()],
            ['POST', '/api/accounting/closing', fn() => AccountingController::closing()],
            ['GET',  '/api/approvals', fn() => AccountingController::listApprovals()],
            ['POST', '/api/approvals', fn() => AccountingController::actionApproval()],
            ['GET',  '/api/audit', fn() => AccountingController::auditTrail()],

            // === RESTAURANT POS / KDS / QR ===
            ['GET',  '/api/restaurant/config', fn() => RestaurantController::getConfig()],
            ['PUT',  '/api/restaurant/config', fn() => RestaurantController::saveConfig()],
            ['POST', '/api/restaurant/config', fn() => RestaurantController::saveConfig()],
            ['GET',  '/api/restaurant/dashboard', fn() => RestaurantController::dashboard()],
            ['GET',  '/api/restaurant/tables', fn() => RestaurantController::listTables()],
            ['POST', '/api/restaurant/tables', fn() => RestaurantController::saveTable()],
            ['GET',  '/api/restaurant/menu', fn() => RestaurantController::listMenu()],
            ['POST', '/api/restaurant/menu', fn() => RestaurantController::saveMenu()],
            ['PUT',  '/api/restaurant/menu', fn() => RestaurantController::saveMenu()],
            ['DELETE','/api/restaurant/menu', fn() => RestaurantController::deleteMenu()],
            ['GET',  '/api/restaurant/orders', fn() => RestaurantController::listOrders()],
            ['POST', '/api/restaurant/orders', fn() => RestaurantController::createOrder()],
            ['PATCH','/api/restaurant/orders', fn() => RestaurantController::updateOrder()],
            ['GET',  '/api/restaurant/kds', fn() => RestaurantController::kds()],
            ['POST', '/api/restaurant/kds', fn() => RestaurantController::kdsUpdate()],
            ['GET',  '/api/restaurant/raw-materials', fn() => RestaurantController::listRawMaterials()],
            ['POST', '/api/restaurant/raw-materials', fn() => RestaurantController::saveRawMaterial()],
            ['GET',  '/api/restaurant/reservations', fn() => RestaurantController::listReservations()],
            ['POST', '/api/restaurant/reservations', fn() => RestaurantController::saveReservation()],
            ['GET',  '/api/restaurant/reports', fn() => RestaurantController::reports()],
            ['GET',  '/api/restaurant/qr/{token}', fn($p) => RestaurantController::qrMenu($p['token'])],
            ['POST', '/api/restaurant/qr/{token}', fn($p) => RestaurantController::qrOrder($p['token'])],

            // === TRANSPORT & LOGISTICS ERP ===
            ['GET',  '/api/transport/dashboard', fn() => TransportController::dashboard()],
            ['GET',  '/api/transport/vehicles', fn() => TransportController::listVehicles()],
            ['POST', '/api/transport/vehicles', fn() => TransportController::saveVehicle()],
            ['DELETE','/api/transport/vehicles/{id}', fn($p) => TransportController::deleteVehicle($p['id'])],
            ['GET',  '/api/transport/drivers', fn() => TransportController::listDrivers()],
            ['POST', '/api/transport/drivers', fn() => TransportController::saveDriver()],
            ['DELETE','/api/transport/drivers/{id}', fn($p) => TransportController::deleteDriver($p['id'])],
            ['GET',  '/api/transport/trips', fn() => TransportController::listTrips()],
            ['POST', '/api/transport/trips', fn() => TransportController::saveTrip()],
            ['DELETE','/api/transport/trips/{id}', fn($p) => TransportController::deleteTrip($p['id'])],
            ['GET',  '/api/transport/fuel', fn() => TransportController::listFuel()],
            ['POST', '/api/transport/fuel', fn() => TransportController::saveFuel()],
            ['GET',  '/api/transport/maintenance', fn() => TransportController::listMaintenance()],
            ['POST', '/api/transport/maintenance', fn() => TransportController::saveMaintenance()],
            ['GET',  '/api/transport/documents', fn() => TransportController::listDocuments()],
            ['POST', '/api/transport/documents', fn() => TransportController::saveDocument()],
            ['GET',  '/api/transport/reports', fn() => TransportController::reports()],

            // === COACHING & INSTITUTE ERP ===
            ['GET',  '/api/coaching/dashboard', fn() => CoachingController::dashboard()],
            ['GET',  '/api/coaching/courses', fn() => CoachingController::listCourses()],
            ['POST', '/api/coaching/courses', fn() => CoachingController::saveCourse()],
            ['GET',  '/api/coaching/faculty', fn() => CoachingController::listFaculty()],
            ['POST', '/api/coaching/faculty', fn() => CoachingController::saveFaculty()],
            ['GET',  '/api/coaching/batches', fn() => CoachingController::listBatches()],
            ['POST', '/api/coaching/batches', fn() => CoachingController::saveBatch()],
            ['GET',  '/api/coaching/students', fn() => CoachingController::listStudents()],
            ['POST', '/api/coaching/students', fn() => CoachingController::saveStudent()],
            ['GET',  '/api/coaching/attendance', fn() => CoachingController::listAttendance()],
            ['POST', '/api/coaching/attendance', fn() => CoachingController::markAttendance()],
            ['GET',  '/api/coaching/fees', fn() => CoachingController::listFees()],
            ['POST', '/api/coaching/fees', fn() => CoachingController::saveFee()],
            ['GET',  '/api/coaching/exams', fn() => CoachingController::listExams()],
            ['POST', '/api/coaching/exams', fn() => CoachingController::saveExam()],
            ['GET',  '/api/coaching/results', fn() => CoachingController::listResults()],
            ['POST', '/api/coaching/results', fn() => CoachingController::saveResult()],
            ['GET',  '/api/coaching/materials', fn() => CoachingController::listMaterials()],
            ['POST', '/api/coaching/materials', fn() => CoachingController::saveMaterial()],

            // === CONSTRUCTION & CONTRACTOR ERP ===
            ['GET',  '/api/construction/dashboard', fn() => ConstructionController::dashboard()],
            ['GET',  '/api/construction/projects', fn() => ConstructionController::listProjects()],
            ['POST', '/api/construction/projects', fn() => ConstructionController::saveProject()],
            ['GET',  '/api/construction/sites', fn() => ConstructionController::listSites()],
            ['POST', '/api/construction/sites', fn() => ConstructionController::saveSite()],
            ['GET',  '/api/construction/materials', fn() => ConstructionController::listMaterials()],
            ['POST', '/api/construction/materials', fn() => ConstructionController::saveMaterial()],
            ['POST', '/api/construction/materials/txn', fn() => ConstructionController::recordMaterialTxn()],
            ['GET',  '/api/construction/labour', fn() => ConstructionController::listLabour()],
            ['POST', '/api/construction/labour', fn() => ConstructionController::saveLabour()],
            ['GET',  '/api/construction/labour/attendance', fn() => ConstructionController::listLabourAttendance()],
            ['POST', '/api/construction/labour/attendance', fn() => ConstructionController::markLabourAttendance()],
            ['GET',  '/api/construction/dpr', fn() => ConstructionController::listDpr()],
            ['POST', '/api/construction/dpr', fn() => ConstructionController::saveDpr()],
            ['GET',  '/api/construction/expenses', fn() => ConstructionController::listExpenses()],
            ['POST', '/api/construction/expenses', fn() => ConstructionController::saveExpense()],
            ['GET',  '/api/construction/measurements', fn() => ConstructionController::listMeasurements()],
            ['POST', '/api/construction/measurements', fn() => ConstructionController::saveMeasurement()],
            ['GET',  '/api/construction/bills', fn() => ConstructionController::listBills()],
            ['POST', '/api/construction/bills', fn() => ConstructionController::saveBill()],
            ['GET',  '/api/construction/reports', fn() => ConstructionController::reports()],

            // === WHATSAPP, SUBSCRIPTION, PAKKU AI, VOICE ===
            ['GET',  '/api/whatsapp/config', fn() => MiscController::getWhatsAppConfig()],
            ['POST', '/api/whatsapp/config', fn() => MiscController::saveWhatsAppConfig()],
            ['POST', '/api/whatsapp/config/test', fn() => MiscController::testWhatsAppConfig()],
            ['GET',  '/api/whatsapp/logs', fn() => MiscController::whatsappLogs()],
            ['POST', '/api/whatsapp/send', fn() => MiscController::whatsappSend()],
            ['POST', '/api/whatsapp/share-link', fn() => MiscController::whatsappShareLink()],
            ['POST', '/api/whatsapp/reminders/run', fn() => MiscController::whatsappRunReminders()],
            ['*',    '/api/whatsapp/webhook', fn() => MiscController::whatsappWebhook()],

            ['GET',  '/api/subscription', fn() => MiscController::getSubscription()],
            ['GET',  '/api/subscription/plans', fn() => MiscController::getPlans()],
            ['GET',  '/api/subscription/entitlements', fn() => MiscController::getEntitlements()],
            ['POST', '/api/subscription/discounts/validate', fn() => MiscController::validateDiscount()],
            ['POST', '/api/subscription/checkout', fn() => MiscController::checkout()],
            ['POST', '/api/subscription/verify', fn() => MiscController::verifyPayment()],
            ['POST', '/api/webhooks/razorpay', fn() => MiscController::razorpayWebhook()],
            ['POST', '/api/webhooks/youpi', fn() => MiscController::youpiWebhook()],

            ['POST', '/api/pakku/chat', fn() => MiscController::pakkuChat()],
            ['POST', '/api/voice/match-party', fn() => MiscController::voiceMatchParty()],
            ['POST', '/api/voice/match-products', fn() => MiscController::voiceMatchProducts()],
            ['POST', '/api/voice/create-invoice', fn() => MiscController::voiceCreateInvoice()],
            ['POST', '/api/voice/save-transaction', fn() => MiscController::voiceSaveTransaction()],

            // === KNOWLEDGE HUB ===
            ['GET',  '/api/v1/knowledge/categories', fn() => KnowledgeController::categories()],
            ['GET',  '/api/v1/knowledge/categories/{slug}', fn($p) => KnowledgeController::categoryBySlug($p['slug'])],
            ['GET',  '/api/v1/knowledge/articles', fn() => KnowledgeController::articles()],
            ['GET',  '/api/v1/knowledge/articles/{slug}', fn($p) => KnowledgeController::articleBySlug($p['slug'])],
            ['GET',  '/api/v1/knowledge/questions', fn() => KnowledgeController::questions()],
            ['GET',  '/api/v1/knowledge/questions/{slug}', fn($p) => KnowledgeController::questionBySlug($p['slug'])],
            ['GET',  '/api/v1/knowledge/search', fn() => KnowledgeController::search()],
            ['POST', '/api/v1/knowledge/feedback', fn() => KnowledgeController::feedback()],
            ['POST', '/api/v1/knowledge/questions/submit', fn() => KnowledgeController::submitQuestion()],

            // === SUPER ADMIN / PLATFORM ADMIN ===
            ['GET',  '/api/platform-admin/overview', fn() => PlatformAdminController::overview()],
            ['GET',  '/api/platform-admin/metrics', fn() => PlatformAdminController::metrics()],
            ['GET',  '/api/platform-admin/businesses', fn() => PlatformAdminController::listBusinesses()],
            ['GET',  '/api/platform-admin/businesses/{id}', fn($p) => PlatformAdminController::showBusiness($p['id'])],
            ['PATCH','/api/platform-admin/businesses/{id}', fn($p) => PlatformAdminController::updateBusiness($p['id'])],
            ['DELETE','/api/platform-admin/businesses/{id}', fn($p) => PlatformAdminController::deleteBusiness($p['id'])],
            ['GET',  '/api/platform-admin/tenants', fn() => PlatformAdminController::listBusinesses()],
            ['GET',  '/api/platform-admin/tenants/{id}', fn($p) => PlatformAdminController::showBusiness($p['id'])],
            ['PATCH','/api/platform-admin/tenants/{id}', fn($p) => PlatformAdminController::updateBusiness($p['id'])],
            ['GET',  '/api/platform-admin/users', fn() => PlatformAdminController::listUsers()],
            ['PATCH','/api/platform-admin/users/{id}', fn($p) => PlatformAdminController::updateUser($p['id'])],
            ['DELETE','/api/platform-admin/users/{id}', fn($p) => PlatformAdminController::deleteUser($p['id'])],
            ['GET',  '/api/platform-admin/subscriptions', fn() => PlatformAdminController::listSubscriptions()],
            ['PATCH','/api/platform-admin/subscriptions/{id}', fn($p) => PlatformAdminController::updateSubscription($p['id'])],
            ['GET',  '/api/platform-admin/plans', fn() => PlatformAdminController::listPlans()],
            ['PUT',  '/api/platform-admin/plans', fn() => PlatformAdminController::savePlan()],
            ['POST', '/api/platform-admin/plans', fn() => PlatformAdminController::savePlan()],
            ['GET',  '/api/platform-admin/payments', fn() => PlatformAdminController::listPayments()],
            ['POST', '/api/platform-admin/payments/reconcile', fn() => PlatformAdminController::reconcilePayments()],
            ['GET',  '/api/platform-admin/discounts', fn() => PlatformAdminController::listDiscounts()],
            ['POST', '/api/platform-admin/discounts', fn() => PlatformAdminController::createDiscount()],
            ['PATCH','/api/platform-admin/discounts/{id}', fn($p) => PlatformAdminController::updateDiscount($p['id'])],
            ['DELETE','/api/platform-admin/discounts/{id}', fn($p) => PlatformAdminController::deleteDiscount($p['id'])],
            ['GET',  '/api/platform-admin/free-khata', fn() => PlatformAdminController::freeKhataStats()],
            ['GET',  '/api/platform-admin/restaurant', fn() => PlatformAdminController::restaurantControl()],
            ['PUT',  '/api/platform-admin/restaurant', fn() => PlatformAdminController::saveRestaurantControl()],
            ['POST', '/api/platform-admin/restaurant', fn() => PlatformAdminController::saveRestaurantControl()],
            ['GET',  '/api/platform-admin/reports', fn() => PlatformAdminController::reports()],
            ['GET',  '/api/platform-admin/settings', fn() => PlatformAdminController::getSettings()],
            ['PUT',  '/api/platform-admin/settings', fn() => PlatformAdminController::saveSettings()],
            ['GET',  '/api/platform-admin/audit-logs', fn() => PlatformAdminController::auditLogs()],
            ['GET',  '/api/v1/admin/knowledge/dashboard', fn() => KnowledgeController::adminDashboard()],
            ['GET',  '/api/v1/admin/knowledge/categories', fn() => KnowledgeController::adminCategories()],
            ['POST', '/api/v1/admin/knowledge/categories', fn() => KnowledgeController::adminCreateCategory()],
            ['GET',  '/api/v1/admin/knowledge/articles', fn() => KnowledgeController::adminArticles()],
            ['POST', '/api/v1/admin/knowledge/articles', fn() => KnowledgeController::adminCreateArticle()],
            ['GET',  '/api/v1/admin/knowledge/questions', fn() => KnowledgeController::adminQuestions()],
            ['POST', '/api/v1/admin/knowledge/questions', fn() => KnowledgeController::adminCreateQuestion()],
            ['GET',  '/api/v1/admin/knowledge/submissions', fn() => KnowledgeController::adminSubmissions()],
        ];
    }
}
