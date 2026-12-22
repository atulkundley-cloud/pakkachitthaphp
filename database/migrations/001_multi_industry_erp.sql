-- PakkaChittha Multi-Industry ERP Expansion Migration (Backward-Compatible / Non-Destructive)
-- Adds Transport & Logistics, Coaching Classes & Institute, and Construction Site & Contractor tables.

-- ==========================================
-- 1. TRANSPORT & LOGISTICS TABLES
-- ==========================================

CREATE TABLE IF NOT EXISTS "TransportVehicle" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "regNumber" TEXT NOT NULL,
    "vehicleType" TEXT NOT NULL DEFAULT 'Truck',
    "ownershipType" TEXT NOT NULL DEFAULT 'OWNED',
    "ownerName" TEXT,
    "chassisNo" TEXT,
    "engineNo" TEXT,
    "capacityText" TEXT,
    "insuranceExpiry" TIMESTAMP(3),
    "permitExpiry" TIMESTAMP(3),
    "fitnessExpiry" TIMESTAMP(3),
    "pucExpiry" TIMESTAMP(3),
    "currentOdometer" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "status" TEXT NOT NULL DEFAULT 'AVAILABLE',
    "notes" TEXT,
    "isActive" BOOLEAN NOT NULL DEFAULT true,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "TransportVehicle_businessId_idx" ON "TransportVehicle"("businessId");
CREATE INDEX IF NOT EXISTS "TransportVehicle_status_idx" ON "TransportVehicle"("status");

CREATE TABLE IF NOT EXISTS "TransportDriver" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "name" TEXT NOT NULL,
    "phone" TEXT,
    "licenseNumber" TEXT,
    "licenseExpiry" TIMESTAMP(3),
    "assignedVehicleId" TEXT REFERENCES "TransportVehicle"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "status" TEXT NOT NULL DEFAULT 'AVAILABLE',
    "advanceBalance" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "address" TEXT,
    "notes" TEXT,
    "isActive" BOOLEAN NOT NULL DEFAULT true,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "TransportDriver_businessId_idx" ON "TransportDriver"("businessId");

CREATE TABLE IF NOT EXISTS "TransportTrip" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "tripNumber" TEXT NOT NULL,
    "customerId" TEXT REFERENCES "Customer"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "customerName" TEXT,
    "vehicleId" TEXT REFERENCES "TransportVehicle"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "driverId" TEXT REFERENCES "TransportDriver"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "origin" TEXT NOT NULL,
    "destination" TEXT NOT NULL,
    "loadingDate" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "deliveryDate" TIMESTAMP(3),
    "materialDesc" TEXT,
    "quantity" TEXT,
    "freightAmount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "advanceReceived" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "remainingAmount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "additionalExpenses" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "status" TEXT NOT NULL DEFAULT 'PLANNED',
    "invoiceId" TEXT,
    "notes" TEXT,
    "isActive" BOOLEAN NOT NULL DEFAULT true,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "TransportTrip_businessId_idx" ON "TransportTrip"("businessId");
CREATE INDEX IF NOT EXISTS "TransportTrip_status_idx" ON "TransportTrip"("status");

CREATE TABLE IF NOT EXISTS "TransportFuelRecord" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "vehicleId" TEXT NOT NULL REFERENCES "TransportVehicle"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "driverId" TEXT REFERENCES "TransportDriver"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "tripId" TEXT REFERENCES "TransportTrip"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "fuelDate" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "fuelType" TEXT NOT NULL DEFAULT 'DIESEL',
    "liters" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "ratePerLiter" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "totalAmount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "odometerReading" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "kmSinceLastFill" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "mileage" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "stationName" TEXT,
    "notes" TEXT,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "TransportFuelRecord_businessId_idx" ON "TransportFuelRecord"("businessId");
CREATE INDEX IF NOT EXISTS "TransportFuelRecord_vehicleId_idx" ON "TransportFuelRecord"("vehicleId");

CREATE TABLE IF NOT EXISTS "TransportMaintenance" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "vehicleId" TEXT NOT NULL REFERENCES "TransportVehicle"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "serviceDate" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "category" TEXT NOT NULL DEFAULT 'SERVICE',
    "description" TEXT NOT NULL,
    "vendorName" TEXT,
    "cost" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "odometerReading" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "nextServiceDueDate" TIMESTAMP(3),
    "status" TEXT NOT NULL DEFAULT 'COMPLETED',
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "TransportMaintenance_businessId_idx" ON "TransportMaintenance"("businessId");

CREATE TABLE IF NOT EXISTS "TransportDocument" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "vehicleId" TEXT REFERENCES "TransportVehicle"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "driverId" TEXT REFERENCES "TransportDriver"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "docType" TEXT NOT NULL,
    "docNumber" TEXT,
    "expiryDate" TIMESTAMP(3),
    "fileUrl" TEXT,
    "notes" TEXT,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "TransportDocument_businessId_idx" ON "TransportDocument"("businessId");

-- ==========================================
-- 2. COACHING CLASSES & INSTITUTE TABLES
-- ==========================================

CREATE TABLE IF NOT EXISTS "CoachingCourse" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "name" TEXT NOT NULL,
    "code" TEXT,
    "durationText" TEXT,
    "courseFee" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "registrationFee" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "description" TEXT,
    "syllabus" TEXT,
    "status" TEXT NOT NULL DEFAULT 'ACTIVE',
    "isActive" BOOLEAN NOT NULL DEFAULT true,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "CoachingCourse_businessId_idx" ON "CoachingCourse"("businessId");

CREATE TABLE IF NOT EXISTS "CoachingFaculty" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "name" TEXT NOT NULL,
    "phone" TEXT,
    "email" TEXT,
    "qualification" TEXT,
    "experienceYears" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "salaryAmount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "subjects" TEXT,
    "status" TEXT NOT NULL DEFAULT 'ACTIVE',
    "isActive" BOOLEAN NOT NULL DEFAULT true,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "CoachingFaculty_businessId_idx" ON "CoachingFaculty"("businessId");

CREATE TABLE IF NOT EXISTS "CoachingBatch" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "courseId" TEXT REFERENCES "CoachingCourse"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "facultyId" TEXT REFERENCES "CoachingFaculty"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "name" TEXT NOT NULL,
    "timings" TEXT,
    "classDays" TEXT,
    "capacity" INTEGER NOT NULL DEFAULT 40,
    "startDate" TIMESTAMP(3),
    "status" TEXT NOT NULL DEFAULT 'ACTIVE',
    "isActive" BOOLEAN NOT NULL DEFAULT true,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "CoachingBatch_businessId_idx" ON "CoachingBatch"("businessId");

CREATE TABLE IF NOT EXISTS "CoachingStudent" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "studentCode" TEXT NOT NULL,
    "name" TEXT NOT NULL,
    "phone" TEXT,
    "guardianName" TEXT,
    "guardianPhone" TEXT,
    "address" TEXT,
    "dob" TIMESTAMP(3),
    "admissionDate" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "courseId" TEXT REFERENCES "CoachingCourse"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "batchId" TEXT REFERENCES "CoachingBatch"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "photoUrl" TEXT,
    "status" TEXT NOT NULL DEFAULT 'ACTIVE',
    "isActive" BOOLEAN NOT NULL DEFAULT true,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "CoachingStudent_businessId_idx" ON "CoachingStudent"("businessId");
CREATE INDEX IF NOT EXISTS "CoachingStudent_batchId_idx" ON "CoachingStudent"("batchId");

CREATE TABLE IF NOT EXISTS "CoachingAttendance" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "batchId" TEXT REFERENCES "CoachingBatch"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "studentId" TEXT REFERENCES "CoachingStudent"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "facultyId" TEXT REFERENCES "CoachingFaculty"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "attendanceDate" DATE NOT NULL,
    "status" TEXT NOT NULL DEFAULT 'PRESENT',
    "remarks" TEXT,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "CoachingAttendance_businessId_idx" ON "CoachingAttendance"("businessId");
CREATE INDEX IF NOT EXISTS "CoachingAttendance_date_idx" ON "CoachingAttendance"("attendanceDate");

CREATE TABLE IF NOT EXISTS "CoachingFeeRecord" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "studentId" TEXT NOT NULL REFERENCES "CoachingStudent"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "courseId" TEXT REFERENCES "CoachingCourse"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "batchId" TEXT REFERENCES "CoachingBatch"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "feeType" TEXT NOT NULL DEFAULT 'TUITION',
    "totalFee" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "discountAmount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "lateFee" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "paidAmount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "balanceDue" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "dueDate" TIMESTAMP(3),
    "paymentMethod" TEXT NOT NULL DEFAULT 'CASH',
    "receiptNumber" TEXT,
    "paidAt" TIMESTAMP(3),
    "status" TEXT NOT NULL DEFAULT 'PENDING',
    "notes" TEXT,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "CoachingFeeRecord_businessId_idx" ON "CoachingFeeRecord"("businessId");
CREATE INDEX IF NOT EXISTS "CoachingFeeRecord_studentId_idx" ON "CoachingFeeRecord"("studentId");

CREATE TABLE IF NOT EXISTS "CoachingExam" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "courseId" TEXT REFERENCES "CoachingCourse"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "batchId" TEXT REFERENCES "CoachingBatch"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "title" TEXT NOT NULL,
    "examDate" TIMESTAMP(3) NOT NULL,
    "maxMarks" DOUBLE PRECISION NOT NULL DEFAULT 100,
    "passingMarks" DOUBLE PRECISION NOT NULL DEFAULT 35,
    "subjectsJson" TEXT,
    "status" TEXT NOT NULL DEFAULT 'SCHEDULED',
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "CoachingExam_businessId_idx" ON "CoachingExam"("businessId");

CREATE TABLE IF NOT EXISTS "CoachingResult" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "examId" TEXT NOT NULL REFERENCES "CoachingExam"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "studentId" TEXT NOT NULL REFERENCES "CoachingStudent"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "marksObtained" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "totalMarks" DOUBLE PRECISION NOT NULL DEFAULT 100,
    "percentage" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "grade" TEXT,
    "passed" BOOLEAN NOT NULL DEFAULT true,
    "remarks" TEXT,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "CoachingResult_businessId_idx" ON "CoachingResult"("businessId");

CREATE TABLE IF NOT EXISTS "CoachingStudyMaterial" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "courseId" TEXT REFERENCES "CoachingCourse"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "batchId" TEXT REFERENCES "CoachingBatch"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "title" TEXT NOT NULL,
    "description" TEXT,
    "fileUrl" TEXT NOT NULL,
    "materialType" TEXT NOT NULL DEFAULT 'PDF',
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "CoachingStudyMaterial_businessId_idx" ON "CoachingStudyMaterial"("businessId");

-- ==========================================
-- 3. CONSTRUCTION SITE & CONTRACTOR TABLES
-- ==========================================

CREATE TABLE IF NOT EXISTS "ConstructionProject" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "projectCode" TEXT NOT NULL,
    "name" TEXT NOT NULL,
    "clientName" TEXT,
    "customerId" TEXT REFERENCES "Customer"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "siteAddress" TEXT,
    "startDate" TIMESTAMP(3),
    "expectedEndDate" TIMESTAMP(3),
    "contractAmount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "projectType" TEXT NOT NULL DEFAULT 'BUILDING',
    "managerName" TEXT,
    "status" TEXT NOT NULL DEFAULT 'ACTIVE',
    "description" TEXT,
    "isActive" BOOLEAN NOT NULL DEFAULT true,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "ConstructionProject_businessId_idx" ON "ConstructionProject"("businessId");

CREATE TABLE IF NOT EXISTS "ConstructionSite" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "projectId" TEXT NOT NULL REFERENCES "ConstructionProject"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "name" TEXT NOT NULL,
    "location" TEXT,
    "supervisorName" TEXT,
    "status" TEXT NOT NULL DEFAULT 'ACTIVE',
    "isActive" BOOLEAN NOT NULL DEFAULT true,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "ConstructionSite_businessId_idx" ON "ConstructionSite"("businessId");

CREATE TABLE IF NOT EXISTS "ConstructionMaterial" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "name" TEXT NOT NULL,
    "category" TEXT NOT NULL DEFAULT 'General',
    "unit" TEXT NOT NULL DEFAULT 'Bag',
    "purchasePrice" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "supplierId" TEXT REFERENCES "Supplier"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "openingStock" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "currentStock" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "lowStockAlert" DOUBLE PRECISION NOT NULL DEFAULT 5,
    "isActive" BOOLEAN NOT NULL DEFAULT true,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "ConstructionMaterial_businessId_idx" ON "ConstructionMaterial"("businessId");

CREATE TABLE IF NOT EXISTS "ConstructionStockTxn" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "materialId" TEXT NOT NULL REFERENCES "ConstructionMaterial"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "projectId" TEXT REFERENCES "ConstructionProject"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "siteId" TEXT REFERENCES "ConstructionSite"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "destinationSiteId" TEXT REFERENCES "ConstructionSite"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "txnType" TEXT NOT NULL,
    "quantity" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "unit" TEXT NOT NULL,
    "unitPrice" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "totalValue" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "supplierId" TEXT REFERENCES "Supplier"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "txnDate" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "recordedByUserId" TEXT,
    "notes" TEXT,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "ConstructionStockTxn_businessId_idx" ON "ConstructionStockTxn"("businessId");
CREATE INDEX IF NOT EXISTS "ConstructionStockTxn_materialId_idx" ON "ConstructionStockTxn"("materialId");

CREATE TABLE IF NOT EXISTS "ConstructionLabour" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "name" TEXT NOT NULL,
    "phone" TEXT,
    "category" TEXT NOT NULL DEFAULT 'Mason',
    "workerType" TEXT NOT NULL DEFAULT 'LABOUR',
    "wageType" TEXT NOT NULL DEFAULT 'DAILY',
    "dailyRate" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "monthlySalary" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "assignedSiteId" TEXT REFERENCES "ConstructionSite"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "advanceBalance" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "status" TEXT NOT NULL DEFAULT 'ACTIVE',
    "isActive" BOOLEAN NOT NULL DEFAULT true,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "ConstructionLabour_businessId_idx" ON "ConstructionLabour"("businessId");

CREATE TABLE IF NOT EXISTS "ConstructionLabourAttendance" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "labourId" TEXT NOT NULL REFERENCES "ConstructionLabour"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "projectId" TEXT REFERENCES "ConstructionProject"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "siteId" TEXT REFERENCES "ConstructionSite"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "attendanceDate" DATE NOT NULL,
    "status" TEXT NOT NULL DEFAULT 'PRESENT',
    "overtimeHours" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "wageEarned" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "isPaid" BOOLEAN NOT NULL DEFAULT false,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "ConstructionLabourAttendance_businessId_idx" ON "ConstructionLabourAttendance"("businessId");

CREATE TABLE IF NOT EXISTS "ConstructionDailyReport" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "projectId" TEXT NOT NULL REFERENCES "ConstructionProject"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "siteId" TEXT REFERENCES "ConstructionSite"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "reportDate" DATE NOT NULL,
    "workDescription" TEXT NOT NULL,
    "workCompleted" TEXT,
    "labourCount" INTEGER NOT NULL DEFAULT 0,
    "materialsConsumed" TEXT,
    "equipmentUsed" TEXT,
    "progressPercent" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "photoUrls" TEXT,
    "remarks" TEXT,
    "submittedByUserId" TEXT,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "ConstructionDailyReport_businessId_idx" ON "ConstructionDailyReport"("businessId");

CREATE TABLE IF NOT EXISTS "ConstructionExpense" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "projectId" TEXT NOT NULL REFERENCES "ConstructionProject"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "siteId" TEXT REFERENCES "ConstructionSite"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "category" TEXT NOT NULL DEFAULT 'MISC',
    "description" TEXT NOT NULL,
    "amount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "expenseDate" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "vendorName" TEXT,
    "receiptUrl" TEXT,
    "paymentMethod" TEXT NOT NULL DEFAULT 'CASH',
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "ConstructionExpense_businessId_idx" ON "ConstructionExpense"("businessId");

CREATE TABLE IF NOT EXISTS "ConstructionMeasurement" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "projectId" TEXT NOT NULL REFERENCES "ConstructionProject"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "siteId" TEXT REFERENCES "ConstructionSite"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "sheetTitle" TEXT NOT NULL DEFAULT 'Measurement Sheet',
    "workItem" TEXT NOT NULL,
    "lengthVal" DOUBLE PRECISION NOT NULL DEFAULT 1,
    "widthVal" DOUBLE PRECISION NOT NULL DEFAULT 1,
    "heightVal" DOUBLE PRECISION NOT NULL DEFAULT 1,
    "quantity" DOUBLE PRECISION NOT NULL DEFAULT 1,
    "unit" TEXT NOT NULL DEFAULT 'SqFt',
    "rate" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "totalAmount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "contractorName" TEXT,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "ConstructionMeasurement_businessId_idx" ON "ConstructionMeasurement"("businessId");

CREATE TABLE IF NOT EXISTS "ConstructionBill" (
    "id" TEXT NOT NULL PRIMARY KEY,
    "businessId" TEXT NOT NULL REFERENCES "Business"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "projectId" TEXT NOT NULL REFERENCES "ConstructionProject"("id") ON DELETE CASCADE ON UPDATE CASCADE,
    "siteId" TEXT REFERENCES "ConstructionSite"("id") ON DELETE SET NULL ON UPDATE CASCADE,
    "billNumber" TEXT NOT NULL,
    "billType" TEXT NOT NULL DEFAULT 'RA_BILL',
    "billDate" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "grossAmount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "retentionPercent" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "retentionAmount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "gstAmount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "netPayable" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "paidAmount" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "balanceDue" DOUBLE PRECISION NOT NULL DEFAULT 0,
    "status" TEXT NOT NULL DEFAULT 'UNPAID',
    "invoiceId" TEXT,
    "notes" TEXT,
    "createdAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP,
    "updatedAt" TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS "ConstructionBill_businessId_idx" ON "ConstructionBill"("businessId");
