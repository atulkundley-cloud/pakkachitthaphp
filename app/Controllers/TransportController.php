<?php
declare(strict_types=1);

class TransportController
{
    public static function dashboard(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];

        $vehicles = Database::fetchAll("SELECT * FROM `TransportVehicle` WHERE businessId = ? AND isActive = 1", [$bizId]);
        $drivers = Database::fetchAll("SELECT * FROM `TransportDriver` WHERE businessId = ? AND isActive = 1", [$bizId]);
        $trips = Database::fetchAll("SELECT * FROM `TransportTrip` WHERE businessId = ? AND isActive = 1 ORDER BY loadingDate DESC", [$bizId]);
        $fuelSum = (float)Database::fetchColumn("SELECT COALESCE(SUM(totalAmount), 0) FROM `TransportFuelRecord` WHERE businessId = ?", [$bizId]);
        $maintSum = (float)Database::fetchColumn("SELECT COALESCE(SUM(cost), 0) FROM `TransportMaintenance` WHERE businessId = ?", [$bizId]);

        $totalVehicles = count($vehicles);
        $availableVehicles = count(array_filter($vehicles, fn($v) => strtoupper((string)$v['status']) === 'AVAILABLE'));
        $onTripVehicles = count(array_filter($vehicles, fn($v) => strtoupper((string)$v['status']) === 'ON_TRIP'));

        $activeStatuses = ['PLANNED', 'VEHICLE_ASSIGNED', 'LOADING', 'IN_TRANSIT'];
        $activeTrips = count(array_filter($trips, fn($t) => in_array(strtoupper((string)$t['status']), $activeStatuses, true)));
        $completedTrips = count(array_filter($trips, fn($t) => in_array(strtoupper((string)$t['status']), ['DELIVERED', 'COMPLETED'], true)));

        $today = gmdate('Y-m-d');
        $totalRevenue = 0.0;
        $todaysRevenue = 0.0;
        $pendingPayments = 0.0;
        $tripExpenses = 0.0;
        $todaysExpenses = 0.0;
        foreach ($trips as $t) {
            if (strtoupper((string)$t['status']) === 'CANCELLED') continue;
            $fAmt = (float)$t['freightAmount'];
            $tExp = (float)$t['additionalExpenses'];
            $totalRevenue += $fAmt;
            $pendingPayments += max(0.0, $fAmt - (float)$t['advanceReceived']);
            $tripExpenses += $tExp;
            if (substr((string)($t['loadingDate'] ?? ''), 0, 10) === $today) {
                $todaysRevenue += $fAmt;
                $todaysExpenses += $tExp;
            }
        }
        $todaysFuel = (float)Database::fetchColumn("SELECT COALESCE(SUM(totalAmount), 0) FROM `TransportFuelRecord` WHERE businessId = ? AND fuelDate >= ?", [$bizId, $today . ' 00:00:00.000']);
        $todaysMaint = (float)Database::fetchColumn("SELECT COALESCE(SUM(cost), 0) FROM `TransportMaintenance` WHERE businessId = ? AND serviceDate >= ?", [$bizId, $today . ' 00:00:00.000']);
        $todaysExpenses = round($todaysExpenses + $todaysFuel + $todaysMaint, 2);
        $totalExpenses = round($fuelSum + $maintSum + $tripExpenses, 2);
        $netProfit = round($totalRevenue - $totalExpenses, 2);

        $cutoff = gmdate('Y-m-d', strtotime('+30 days'));
        $expiryAlerts = [];
        foreach ($vehicles as $v) {
            foreach (['insuranceExpiry' => 'Insurance', 'permitExpiry' => 'Permit', 'fitnessExpiry' => 'Fitness', 'pucExpiry' => 'PUC'] as $col => $label) {
                if (!empty($v[$col]) && substr((string)$v[$col], 0, 10) <= $cutoff) {
                    $expiryAlerts[] = ['entity' => $v['regNumber'], 'type' => $label, 'expiryDate' => substr((string)$v[$col], 0, 10)];
                }
            }
        }
        foreach ($drivers as $d) {
            if (!empty($d['licenseExpiry']) && substr((string)$d['licenseExpiry'], 0, 10) <= $cutoff) {
                $expiryAlerts[] = ['entity' => $d['name'], 'type' => 'Driving Licence', 'expiryDate' => substr((string)$d['licenseExpiry'], 0, 10)];
            }
        }

        Helpers::jsonResponse([
            'success' => true,
            'summary' => [
                'totalVehicles' => $totalVehicles,
                'availableVehicles' => $availableVehicles,
                'vehiclesOnTrip' => $onTripVehicles,
                'totalDrivers' => count($drivers),
                'activeTrips' => $activeTrips,
                'completedTrips' => $completedTrips,
                'pendingPayments' => round($pendingPayments, 2),
                'totalRevenue' => round($totalRevenue, 2),
                'todaysRevenue' => round($todaysRevenue, 2),
                'totalExpenses' => $totalExpenses,
                'todaysExpenses' => $todaysExpenses,
                'netProfit' => $netProfit,
            ],
            'expiryAlerts' => $expiryAlerts,
            'recentTrips' => array_slice($trips, 0, 10),
        ]);
    }

    public static function listVehicles(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `TransportVehicle` WHERE businessId = ? AND isActive = 1 ORDER BY createdAt DESC", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'vehicles' => $rows]);
    }

    public static function saveVehicle(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $reg = strtoupper(trim((string)($body['regNumber'] ?? '')));
        if ($reg === '') Helpers::errorResponse('Vehicle registration number is required.', 400);
        $now = Database::now();
        $data = [
            'regNumber' => $reg,
            'vehicleType' => trim((string)($body['vehicleType'] ?? 'Truck')) ?: 'Truck',
            'ownershipType' => strtoupper(trim((string)($body['ownershipType'] ?? 'OWNED'))),
            'ownerName' => $body['ownerName'] ?? null,
            'chassisNo' => $body['chassisNo'] ?? null,
            'engineNo' => $body['engineNo'] ?? null,
            'capacityText' => $body['capacityText'] ?? null,
            'insuranceExpiry' => !empty($body['insuranceExpiry']) ? substr((string)$body['insuranceExpiry'], 0, 10) . ' 00:00:00.000' : null,
            'permitExpiry' => !empty($body['permitExpiry']) ? substr((string)$body['permitExpiry'], 0, 10) . ' 00:00:00.000' : null,
            'fitnessExpiry' => !empty($body['fitnessExpiry']) ? substr((string)$body['fitnessExpiry'], 0, 10) . ' 00:00:00.000' : null,
            'pucExpiry' => !empty($body['pucExpiry']) ? substr((string)$body['pucExpiry'], 0, 10) . ' 00:00:00.000' : null,
            'currentOdometer' => (float)($body['currentOdometer'] ?? 0),
            'status' => strtoupper(trim((string)($body['status'] ?? 'AVAILABLE'))),
            'notes' => $body['notes'] ?? null,
            'updatedAt' => $now,
        ];
        if (!empty($body['id'])) {
            Database::updateById('TransportVehicle', (string)$body['id'], $data);
            $id = (string)$body['id'];
        } else {
            $data['id'] = Database::cuid();
            $data['businessId'] = $bizId;
            $data['isActive'] = true;
            $data['createdAt'] = $now;
            $id = Database::insert('TransportVehicle', $data);
        }
        Helpers::jsonResponse(['success' => true, 'vehicle' => Database::fetch("SELECT * FROM `TransportVehicle` WHERE id = ?", [$id])], 201);
    }

    public static function deleteVehicle(string $id): void
    {
        $session = Auth::requireTenantAccess();
        Database::execute("UPDATE `TransportVehicle` SET isActive = 0, updatedAt = ? WHERE id = ? AND businessId = ?", [Database::now(), $id, $session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function listDrivers(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT d.*, v.regNumber AS assignedVehicleReg
             FROM `TransportDriver` d LEFT JOIN `TransportVehicle` v ON v.id = d.assignedVehicleId
             WHERE d.businessId = ? AND d.isActive = 1 ORDER BY d.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'drivers' => $rows]);
    }

    public static function saveDriver(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') Helpers::errorResponse('Driver name is required.', 400);
        $now = Database::now();
        $data = [
            'name' => $name,
            'phone' => $body['phone'] ?? null,
            'licenseNumber' => $body['licenseNumber'] ?? null,
            'licenseExpiry' => !empty($body['licenseExpiry']) ? substr((string)$body['licenseExpiry'], 0, 10) . ' 00:00:00.000' : null,
            'assignedVehicleId' => !empty($body['assignedVehicleId']) ? $body['assignedVehicleId'] : null,
            'status' => strtoupper(trim((string)($body['status'] ?? 'AVAILABLE'))),
            'advanceBalance' => (float)($body['advanceBalance'] ?? 0),
            'address' => $body['address'] ?? null,
            'notes' => $body['notes'] ?? null,
            'updatedAt' => $now,
        ];
        if (!empty($body['id'])) {
            Database::updateById('TransportDriver', (string)$body['id'], $data);
            $id = (string)$body['id'];
        } else {
            $data['id'] = Database::cuid();
            $data['businessId'] = $bizId;
            $data['isActive'] = true;
            $data['createdAt'] = $now;
            $id = Database::insert('TransportDriver', $data);
        }
        Helpers::jsonResponse(['success' => true, 'driver' => Database::fetch("SELECT * FROM `TransportDriver` WHERE id = ?", [$id])], 201);
    }

    public static function deleteDriver(string $id): void
    {
        $session = Auth::requireTenantAccess();
        Database::execute("UPDATE `TransportDriver` SET isActive = 0, updatedAt = ? WHERE id = ? AND businessId = ?", [Database::now(), $id, $session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function listTrips(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT t.*, v.regNumber AS vehicleReg, d.name AS driverName
             FROM `TransportTrip` t
             LEFT JOIN `TransportVehicle` v ON v.id = t.vehicleId
             LEFT JOIN `TransportDriver` d ON d.id = t.driverId
             WHERE t.businessId = ? AND t.isActive = 1 ORDER BY t.loadingDate DESC, t.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'trips' => $rows]);
    }

    public static function saveTrip(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $origin = trim((string)($body['origin'] ?? ''));
        $dest = trim((string)($body['destination'] ?? ''));
        if ($origin === '' || $dest === '') Helpers::errorResponse('Starting location and destination are required.', 400);

        $freight = round((float)($body['freightAmount'] ?? 0), 2);
        $advance = round((float)($body['advanceReceived'] ?? 0), 2);
        $remaining = round(max(0.0, $freight - $advance), 2);
        $status = strtoupper(trim((string)($body['status'] ?? 'PLANNED')));
        $now = Database::now();

        $data = [
            'customerId' => !empty($body['customerId']) ? $body['customerId'] : null,
            'customerName' => $body['customerName'] ?? null,
            'vehicleId' => !empty($body['vehicleId']) ? $body['vehicleId'] : null,
            'driverId' => !empty($body['driverId']) ? $body['driverId'] : null,
            'origin' => $origin,
            'destination' => $dest,
            'loadingDate' => !empty($body['loadingDate']) ? substr((string)$body['loadingDate'], 0, 10) . ' 00:00:00.000' : $now,
            'deliveryDate' => !empty($body['deliveryDate']) ? substr((string)$body['deliveryDate'], 0, 10) . ' 00:00:00.000' : null,
            'materialDesc' => $body['materialDesc'] ?? null,
            'quantity' => $body['quantity'] ?? null,
            'freightAmount' => $freight,
            'advanceReceived' => $advance,
            'remainingAmount' => $remaining,
            'additionalExpenses' => round((float)($body['additionalExpenses'] ?? 0), 2),
            'status' => $status,
            'notes' => $body['notes'] ?? null,
            'updatedAt' => $now,
        ];

        Database::beginTransaction();
        try {
            if (!empty($body['id'])) {
                $id = (string)$body['id'];
                Database::updateById('TransportTrip', $id, $data);
            } else {
                $count = (int)Database::fetchColumn("SELECT COUNT(*) FROM `TransportTrip` WHERE businessId = ?", [$bizId]);
                $data['id'] = Database::cuid();
                $data['businessId'] = $bizId;
                $data['tripNumber'] = sprintf('TRP-%s-%04d', gmdate('Y'), $count + 1);
                $data['isActive'] = true;
                $data['createdAt'] = $now;
                $id = Database::insert('TransportTrip', $data);
            }
            if (!empty($data['vehicleId'])) {
                $vStatus = in_array($status, ['IN_TRANSIT', 'LOADING', 'VEHICLE_ASSIGNED'], true) ? 'ON_TRIP' : 'AVAILABLE';
                Database::updateById('TransportVehicle', (string)$data['vehicleId'], ['status' => $vStatus, 'updatedAt' => $now]);
            }
            Database::commit();
            Helpers::jsonResponse(['success' => true, 'trip' => Database::fetch("SELECT * FROM `TransportTrip` WHERE id = ?", [$id])], 201);
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse($e->getMessage(), 400);
        }
    }

    public static function deleteTrip(string $id): void
    {
        $session = Auth::requireTenantAccess();
        Database::execute("UPDATE `TransportTrip` SET isActive = 0, updatedAt = ? WHERE id = ? AND businessId = ?", [Database::now(), $id, $session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function listFuel(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT f.*, v.regNumber AS vehicleReg, d.name AS driverName
             FROM `TransportFuelRecord` f
             LEFT JOIN `TransportVehicle` v ON v.id = f.vehicleId
             LEFT JOIN `TransportDriver` d ON d.id = f.driverId
             WHERE f.businessId = ? ORDER BY f.fuelDate DESC, f.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'records' => $rows]);
    }

    public static function saveFuel(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $vehicleId = trim((string)($body['vehicleId'] ?? ''));
        $liters = round((float)($body['liters'] ?? 0), 2);
        $rate = round((float)($body['ratePerLiter'] ?? 0), 2);
        if ($vehicleId === '' || $liters <= 0) Helpers::errorResponse('Vehicle and positive fuel liters required.', 400);

        $vehicle = Database::fetch("SELECT id, currentOdometer FROM `TransportVehicle` WHERE id = ? AND businessId = ?", [$vehicleId, $bizId]);
        if (!$vehicle) Helpers::errorResponse('Vehicle not found.', 404);

        $odo = round((float)($body['odometerReading'] ?? 0), 2);
        $prevOdo = (float)($vehicle['currentOdometer'] ?? 0);
        $km = ($odo > $prevOdo && $prevOdo > 0) ? round($odo - $prevOdo, 2) : 0.0;
        $mileage = ($km > 0 && $liters > 0) ? round($km / $liters, 2) : 0.0;
        $total = !empty($body['totalAmount']) ? round((float)$body['totalAmount'], 2) : round($liters * $rate, 2);
        $now = Database::now();

        $id = Database::insert('TransportFuelRecord', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'vehicleId' => $vehicleId,
            'driverId' => !empty($body['driverId']) ? $body['driverId'] : null,
            'tripId' => !empty($body['tripId']) ? $body['tripId'] : null,
            'fuelDate' => !empty($body['fuelDate']) ? substr((string)$body['fuelDate'], 0, 10) . ' 00:00:00.000' : $now,
            'fuelType' => strtoupper(trim((string)($body['fuelType'] ?? 'DIESEL'))),
            'liters' => $liters,
            'ratePerLiter' => $rate,
            'totalAmount' => $total,
            'odometerReading' => $odo,
            'kmSinceLastFill' => $km,
            'mileage' => $mileage,
            'stationName' => $body['stationName'] ?? null,
            'notes' => $body['notes'] ?? null,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        if ($odo > $prevOdo) {
            Database::updateById('TransportVehicle', $vehicleId, ['currentOdometer' => $odo, 'updatedAt' => $now]);
        }
        Helpers::jsonResponse(['success' => true, 'record' => Database::fetch("SELECT * FROM `TransportFuelRecord` WHERE id = ?", [$id])], 201);
    }

    public static function listMaintenance(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT m.*, v.regNumber AS vehicleReg
             FROM `TransportMaintenance` m LEFT JOIN `TransportVehicle` v ON v.id = m.vehicleId
             WHERE m.businessId = ? ORDER BY m.serviceDate DESC, m.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'records' => $rows]);
    }

    public static function saveMaintenance(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $vehicleId = trim((string)($body['vehicleId'] ?? ''));
        $desc = trim((string)($body['description'] ?? ''));
        if ($vehicleId === '' || $desc === '') Helpers::errorResponse('Vehicle and description required.', 400);
        $now = Database::now();
        $id = Database::insert('TransportMaintenance', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'vehicleId' => $vehicleId,
            'serviceDate' => !empty($body['serviceDate']) ? substr((string)$body['serviceDate'], 0, 10) . ' 00:00:00.000' : $now,
            'category' => strtoupper(trim((string)($body['category'] ?? 'SERVICE'))),
            'description' => $desc,
            'vendorName' => $body['vendorName'] ?? null,
            'cost' => round((float)($body['cost'] ?? 0), 2),
            'odometerReading' => round((float)($body['odometerReading'] ?? 0), 2),
            'nextServiceDueDate' => !empty($body['nextServiceDueDate']) ? substr((string)$body['nextServiceDueDate'], 0, 10) . ' 00:00:00.000' : null,
            'status' => strtoupper(trim((string)($body['status'] ?? 'COMPLETED'))),
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'record' => Database::fetch("SELECT * FROM `TransportMaintenance` WHERE id = ?", [$id])], 201);
    }

    public static function reports(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $vehicleStats = Database::fetchAll(
            "SELECT v.id, v.regNumber, v.vehicleType,
                    COUNT(DISTINCT t.id) AS tripCount,
                    COALESCE(SUM(t.freightAmount), 0) AS revenue,
                    COALESCE(SUM(t.additionalExpenses), 0) AS tripExpenses
             FROM `TransportVehicle` v
             LEFT JOIN `TransportTrip` t ON t.vehicleId = v.id AND t.isActive = 1 AND t.status != 'CANCELLED'
             WHERE v.businessId = ? AND v.isActive = 1
             GROUP BY v.id, v.regNumber, v.vehicleType",
            [$bizId]
        );
        foreach ($vehicleStats as &$vs) {
            $fuel = (float)Database::fetchColumn("SELECT COALESCE(SUM(totalAmount), 0) FROM `TransportFuelRecord` WHERE vehicleId = ? AND businessId = ?", [$vs['id'], $bizId]);
            $maint = (float)Database::fetchColumn("SELECT COALESCE(SUM(cost), 0) FROM `TransportMaintenance` WHERE vehicleId = ? AND businessId = ?", [$vs['id'], $bizId]);
            $vs['fuelCost'] = round($fuel, 2);
            $vs['maintenanceCost'] = round($maint, 2);
            $vs['revenue'] = round((float)$vs['revenue'], 2);
            $vs['profit'] = round($vs['revenue'] - (float)$vs['tripExpenses'] - $fuel - $maint, 2);
        }
        Helpers::jsonResponse(['success' => true, 'vehicleProfitability' => $vehicleStats]);
    }

    public static function listDocuments(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT doc.*, v.regNumber AS vehicleReg, d.name AS driverName
             FROM `TransportDocument` doc
             LEFT JOIN `TransportVehicle` v ON v.id = doc.vehicleId
             LEFT JOIN `TransportDriver` d ON d.id = doc.driverId
             WHERE doc.businessId = ? ORDER BY doc.expiryDate ASC, doc.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'documents' => $rows]);
    }

    public static function saveDocument(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $docType = trim((string)($body['docType'] ?? ''));
        if ($docType === '') Helpers::errorResponse('Document type is required.', 400);
        $now = Database::now();
        $id = Database::insert('TransportDocument', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'vehicleId' => !empty($body['vehicleId']) ? $body['vehicleId'] : null,
            'driverId' => !empty($body['driverId']) ? $body['driverId'] : null,
            'docType' => $docType,
            'docNumber' => $body['docNumber'] ?? null,
            'expiryDate' => !empty($body['expiryDate']) ? substr((string)$body['expiryDate'], 0, 10) . ' 00:00:00.000' : null,
            'fileUrl' => $body['fileUrl'] ?? null,
            'notes' => $body['notes'] ?? null,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'document' => Database::fetch("SELECT * FROM `TransportDocument` WHERE id = ?", [$id])], 201);
    }
}
