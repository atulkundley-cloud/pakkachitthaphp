SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `AccountantBusinessAccess`;
CREATE TABLE `AccountantBusinessAccess` (
  `id` VARCHAR(191) NOT NULL,
  `userId` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `grantedByUserId` VARCHAR(191) NOT NULL,
  `branchScope` VARCHAR(64) NOT NULL,
  `branchIds` JSON NOT NULL,
  `fyScope` VARCHAR(64) NOT NULL,
  `financialYears` JSON NOT NULL,
  `permissions` JSON NOT NULL,
  `canApproveSensitive` TINYINT(1) NOT NULL,
  `canFileGst` TINYINT(1) NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `revokedAt` DATETIME(3) NULL,
  `revokedReason` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_AccountantBusinessAccess_userId` (`userId`),
  KEY `idx_AccountantBusinessAccess_businessId` (`businessId`),
  KEY `idx_AccountantBusinessAccess_grantedByUserId` (`grantedByUserId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `AccountantInvitation`;
CREATE TABLE `AccountantInvitation` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `invitedEmail` LONGTEXT NOT NULL,
  `invitedName` LONGTEXT NULL,
  `invitedByUserId` VARCHAR(191) NOT NULL,
  `tokenHash` VARCHAR(191) NOT NULL,
  `branchScope` VARCHAR(64) NOT NULL,
  `branchIds` JSON NOT NULL,
  `fyScope` VARCHAR(64) NOT NULL,
  `financialYears` JSON NOT NULL,
  `permissions` JSON NOT NULL,
  `canApproveSensitive` TINYINT(1) NOT NULL,
  `canFileGst` TINYINT(1) NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `acceptedByUserId` VARCHAR(191) NULL,
  `acceptedAt` DATETIME(3) NULL,
  `revokedAt` DATETIME(3) NULL,
  `expiresAt` DATETIME(3) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_AccountantInvitation_businessId` (`businessId`),
  KEY `idx_AccountantInvitation_invitedByUserId` (`invitedByUserId`),
  KEY `idx_AccountantInvitation_tokenHash` (`tokenHash`),
  KEY `idx_AccountantInvitation_acceptedByUserId` (`acceptedByUserId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `AccountingGroup`;
CREATE TABLE `AccountingGroup` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `description` LONGTEXT NULL,
  `type` VARCHAR(64) NOT NULL,
  `parentGroupId` VARCHAR(191) NULL,
  `sortOrder` INT NOT NULL,
  `isSystem` TINYINT(1) NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_AccountingGroup_businessId` (`businessId`),
  KEY `idx_AccountingGroup_parentGroupId` (`parentGroupId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `ApprovalRequest`;
CREATE TABLE `ApprovalRequest` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `requestedByUserId` VARCHAR(191) NOT NULL,
  `decidedByUserId` VARCHAR(191) NULL,
  `requestType` LONGTEXT NOT NULL,
  `entityType` LONGTEXT NOT NULL,
  `entityId` VARCHAR(191) NULL,
  `title` LONGTEXT NOT NULL,
  `summary` LONGTEXT NULL,
  `payload` JSON NULL,
  `status` VARCHAR(64) NOT NULL,
  `decisionNotes` LONGTEXT NULL,
  `decidedAt` DATETIME(3) NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ApprovalRequest_businessId` (`businessId`),
  KEY `idx_ApprovalRequest_requestedByUserId` (`requestedByUserId`),
  KEY `idx_ApprovalRequest_decidedByUserId` (`decidedByUserId`),
  KEY `idx_ApprovalRequest_entityId` (`entityId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `AuditEvent`;
CREATE TABLE `AuditEvent` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `actorUserId` VARCHAR(191) NOT NULL,
  `actorEmail` LONGTEXT NULL,
  `actorName` LONGTEXT NULL,
  `actorRole` LONGTEXT NULL,
  `action` LONGTEXT NOT NULL,
  `entityType` LONGTEXT NOT NULL,
  `entityId` VARCHAR(191) NULL,
  `previousValue` JSON NULL,
  `newValue` JSON NULL,
  `reason` LONGTEXT NULL,
  `ipAddress` LONGTEXT NULL,
  `userAgent` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_AuditEvent_businessId` (`businessId`),
  KEY `idx_AuditEvent_actorUserId` (`actorUserId`),
  KEY `idx_AuditEvent_entityId` (`entityId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Branch`;
CREATE TABLE `Branch` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `code` VARCHAR(191) NOT NULL,
  `gstin` VARCHAR(191) NULL,
  `state` LONGTEXT NULL,
  `city` LONGTEXT NULL,
  `address` LONGTEXT NULL,
  `isDefault` TINYINT(1) NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Branch_businessId` (`businessId`),
  KEY `idx_Branch_code` (`code`),
  KEY `idx_Branch_gstin` (`gstin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Business`;
CREATE TABLE `Business` (
  `id` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `legalName` LONGTEXT NULL,
  `tradeType` LONGTEXT NULL,
  `gstin` VARCHAR(191) NULL,
  `city` LONGTEXT NULL,
  `state` LONGTEXT NULL,
  `phone` VARCHAR(191) NULL,
  `email` VARCHAR(191) NULL,
  `currency` VARCHAR(191) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `allowNegativeStock` TINYINT(1) NOT NULL,
  `address` LONGTEXT NULL,
  `pincode` LONGTEXT NULL,
  `bankName` LONGTEXT NULL,
  `bankAccountNumber` LONGTEXT NULL,
  `bankIfsc` LONGTEXT NULL,
  `bankUpiId` VARCHAR(191) NULL,
  `invoiceTerms` LONGTEXT NULL,
  `logoUrl` LONGTEXT NULL,
  `isDemo` TINYINT(1) NOT NULL,
  `invoiceLanguage` VARCHAR(191) NULL,
  `upiBeneficiaryName` LONGTEXT NULL,
  `upiQrImageUrl` LONGTEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Business_gstin` (`gstin`),
  KEY `idx_Business_phone` (`phone`),
  KEY `idx_Business_email` (`email`),
  KEY `idx_Business_currency` (`currency`),
  KEY `idx_Business_bankUpiId` (`bankUpiId`),
  KEY `idx_Business_invoiceLanguage` (`invoiceLanguage`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `BusinessMembership`;
CREATE TABLE `BusinessMembership` (
  `id` VARCHAR(191) NOT NULL,
  `userId` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `role` VARCHAR(64) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `branchIds` JSON NOT NULL,
  `financialYears` JSON NOT NULL,
  `permissions` JSON NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `invitedByUserId` VARCHAR(191) NULL,
  `revokedAt` DATETIME(3) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_BusinessMembership_userId` (`userId`),
  KEY `idx_BusinessMembership_businessId` (`businessId`),
  KEY `idx_BusinessMembership_invitedByUserId` (`invitedByUserId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `CreditDebitNote`;
CREATE TABLE `CreditDebitNote` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `noteType` VARCHAR(64) NOT NULL,
  `noteNumber` LONGTEXT NOT NULL,
  `noteDate` DATETIME(3) NOT NULL,
  `originalInvoiceId` VARCHAR(191) NULL,
  `originalInvoiceNumber` LONGTEXT NULL,
  `customerId` VARCHAR(191) NULL,
  `supplierId` VARCHAR(191) NULL,
  `partyName` LONGTEXT NOT NULL,
  `partyGstin` LONGTEXT NULL,
  `reason` LONGTEXT NOT NULL,
  `taxableValue` DOUBLE NOT NULL,
  `taxTotal` DOUBLE NOT NULL,
  `cgstTotal` DOUBLE NOT NULL,
  `sgstTotal` DOUBLE NOT NULL,
  `igstTotal` DOUBLE NOT NULL,
  `total` DOUBLE NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_CreditDebitNote_businessId` (`businessId`),
  KEY `idx_CreditDebitNote_originalInvoiceId` (`originalInvoiceId`),
  KEY `idx_CreditDebitNote_customerId` (`customerId`),
  KEY `idx_CreditDebitNote_supplierId` (`supplierId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Customer`;
CREATE TABLE `Customer` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `mobile` VARCHAR(191) NOT NULL,
  `email` VARCHAR(191) NULL,
  `billingAddress` LONGTEXT NULL,
  `shippingAddress` LONGTEXT NULL,
  `gstin` VARCHAR(191) NULL,
  `openingBalance` DOUBLE NOT NULL,
  `notes` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `optedOutWhatsApp` TINYINT(1) NOT NULL,
  `lastReminderSentAt` DATETIME(3) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Customer_businessId` (`businessId`),
  KEY `idx_Customer_mobile` (`mobile`),
  KEY `idx_Customer_email` (`email`),
  KEY `idx_Customer_gstin` (`gstin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `DiscountCode`;
CREATE TABLE `DiscountCode` (
  `id` VARCHAR(191) NOT NULL,
  `code` VARCHAR(191) NOT NULL,
  `description` LONGTEXT NULL,
  `type` LONGTEXT NOT NULL,
  `value` DOUBLE NOT NULL,
  `applicablePlans` LONGTEXT NOT NULL,
  `applicableDurations` LONGTEXT NOT NULL,
  `maxDiscountAmount` DOUBLE NULL,
  `minPurchaseAmount` DOUBLE NULL,
  `totalUsageLimit` INT NULL,
  `usedCount` INT NOT NULL,
  `perCustomerLimit` INT NULL,
  `startDate` DATETIME(3) NULL,
  `expiryDate` DATETIME(3) NULL,
  `newCustomersOnly` TINYINT(1) NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `createdBy` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_DiscountCode_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `DiscountUsage`;
CREATE TABLE `DiscountUsage` (
  `id` VARCHAR(191) NOT NULL,
  `discountCodeId` VARCHAR(191) NOT NULL,
  `userId` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NULL,
  `orderId` VARCHAR(191) NULL,
  `paymentId` VARCHAR(191) NULL,
  `originalAmount` DOUBLE NOT NULL,
  `discountAmount` DOUBLE NOT NULL,
  `finalAmount` DOUBLE NOT NULL,
  `usedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_DiscountUsage_discountCodeId` (`discountCodeId`),
  KEY `idx_DiscountUsage_userId` (`userId`),
  KEY `idx_DiscountUsage_businessId` (`businessId`),
  KEY `idx_DiscountUsage_orderId` (`orderId`),
  KEY `idx_DiscountUsage_paymentId` (`paymentId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Expense`;
CREATE TABLE `Expense` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `category` VARCHAR(191) NOT NULL,
  `payee` LONGTEXT NOT NULL,
  `amount` DOUBLE NOT NULL,
  `paymentMethod` VARCHAR(64) NOT NULL,
  `expenseDate` DATETIME(3) NOT NULL,
  `referenceNumber` LONGTEXT NULL,
  `notes` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Expense_businessId` (`businessId`),
  KEY `idx_Expense_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `FeatureFlag`;
CREATE TABLE `FeatureFlag` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NULL,
  `key` VARCHAR(191) NOT NULL,
  `enabled` TINYINT(1) NOT NULL,
  `metadata` JSON NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_FeatureFlag_businessId` (`businessId`),
  KEY `idx_FeatureFlag_key` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `FinancialYear`;
CREATE TABLE `FinancialYear` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `code` VARCHAR(191) NOT NULL,
  `label` LONGTEXT NOT NULL,
  `startDate` DATETIME(3) NOT NULL,
  `endDate` DATETIME(3) NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `isClosed` TINYINT(1) NOT NULL,
  `lockedUntil` DATETIME(3) NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_FinancialYear_businessId` (`businessId`),
  KEY `idx_FinancialYear_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Gstr2bEntry`;
CREATE TABLE `Gstr2bEntry` (
  `id` VARCHAR(191) NOT NULL,
  `importId` VARCHAR(191) NOT NULL,
  `supplierGstin` LONGTEXT NOT NULL,
  `supplierName` LONGTEXT NULL,
  `invoiceNumber` VARCHAR(191) NOT NULL,
  `invoiceDate` DATETIME(3) NOT NULL,
  `invoiceType` LONGTEXT NOT NULL,
  `placeOfSupply` LONGTEXT NULL,
  `taxableValue` DOUBLE NOT NULL,
  `cgstAmount` DOUBLE NOT NULL,
  `sgstAmount` DOUBLE NOT NULL,
  `igstAmount` DOUBLE NOT NULL,
  `totalAmount` DOUBLE NOT NULL,
  `itcAvailability` LONGTEXT NOT NULL,
  `reconciliationStatus` LONGTEXT NOT NULL,
  `matchedPurchaseId` VARCHAR(191) NULL,
  `matchNotes` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Gstr2bEntry_importId` (`importId`),
  KEY `idx_Gstr2bEntry_invoiceNumber` (`invoiceNumber`),
  KEY `idx_Gstr2bEntry_matchedPurchaseId` (`matchedPurchaseId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Gstr2bImport`;
CREATE TABLE `Gstr2bImport` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `returnPeriod` LONGTEXT NOT NULL,
  `financialYear` LONGTEXT NOT NULL,
  `sourceFileName` LONGTEXT NULL,
  `totalInvoices` INT NOT NULL,
  `totalTaxable` DOUBLE NOT NULL,
  `totalCgst` DOUBLE NOT NULL,
  `totalSgst` DOUBLE NOT NULL,
  `totalIgst` DOUBLE NOT NULL,
  `matchedCount` INT NOT NULL,
  `mismatchCount` INT NOT NULL,
  `missingInBooksCount` INT NOT NULL,
  `missingIn2bCount` INT NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Gstr2bImport_businessId` (`businessId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Household`;
CREATE TABLE `Household` (
  `id` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `currency` VARCHAR(191) NOT NULL,
  `monthlyBudget` DOUBLE NULL,
  `budgetStartDay` INT NOT NULL,
  `isArchived` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Household_currency` (`currency`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `HouseholdCategory`;
CREATE TABLE `HouseholdCategory` (
  `id` VARCHAR(191) NOT NULL,
  `householdId` VARCHAR(191) NULL,
  `name` LONGTEXT NOT NULL,
  `type` VARCHAR(64) NOT NULL,
  `icon` LONGTEXT NULL,
  `color` LONGTEXT NULL,
  `monthlyBudget` DOUBLE NULL,
  `isDefault` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `isArchived` TINYINT(1) NOT NULL,
  `subcategories` JSON NULL,
  PRIMARY KEY (`id`),
  KEY `idx_HouseholdCategory_householdId` (`householdId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `HouseholdExpenseContribution`;
CREATE TABLE `HouseholdExpenseContribution` (
  `id` VARCHAR(191) NOT NULL,
  `transactionId` VARCHAR(191) NOT NULL,
  `memberId` VARCHAR(191) NOT NULL,
  `amount` DOUBLE NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_HouseholdExpenseContribution_transactionId` (`transactionId`),
  KEY `idx_HouseholdExpenseContribution_memberId` (`memberId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `HouseholdExpenseSplit`;
CREATE TABLE `HouseholdExpenseSplit` (
  `id` VARCHAR(191) NOT NULL,
  `transactionId` VARCHAR(191) NOT NULL,
  `memberId` VARCHAR(191) NOT NULL,
  `allocatedAmount` DOUBLE NOT NULL,
  `notes` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_HouseholdExpenseSplit_transactionId` (`transactionId`),
  KEY `idx_HouseholdExpenseSplit_memberId` (`memberId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `HouseholdInvitation`;
CREATE TABLE `HouseholdInvitation` (
  `id` VARCHAR(191) NOT NULL,
  `householdId` VARCHAR(191) NOT NULL,
  `inviterId` VARCHAR(191) NOT NULL,
  `inviteeEmail` LONGTEXT NULL,
  `inviteToken` LONGTEXT NOT NULL,
  `role` VARCHAR(64) NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `expiresAt` DATETIME(3) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_HouseholdInvitation_householdId` (`householdId`),
  KEY `idx_HouseholdInvitation_inviterId` (`inviterId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `HouseholdMember`;
CREATE TABLE `HouseholdMember` (
  `id` VARCHAR(191) NOT NULL,
  `householdId` VARCHAR(191) NOT NULL,
  `userId` VARCHAR(191) NULL,
  `role` VARCHAR(64) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `isDirectRecord` TINYINT(1) NOT NULL,
  `name` LONGTEXT NULL,
  `phone` VARCHAR(191) NULL,
  `relationship` LONGTEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_HouseholdMember_householdId` (`householdId`),
  KEY `idx_HouseholdMember_userId` (`userId`),
  KEY `idx_HouseholdMember_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `HouseholdMonthlyBudget`;
CREATE TABLE `HouseholdMonthlyBudget` (
  `id` VARCHAR(191) NOT NULL,
  `householdId` VARCHAR(191) NOT NULL,
  `monthYear` LONGTEXT NOT NULL,
  `amount` DOUBLE NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_HouseholdMonthlyBudget_householdId` (`householdId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `HouseholdSettlement`;
CREATE TABLE `HouseholdSettlement` (
  `id` VARCHAR(191) NOT NULL,
  `householdId` VARCHAR(191) NOT NULL,
  `payerMemberId` VARCHAR(191) NOT NULL,
  `receiverMemberId` VARCHAR(191) NOT NULL,
  `amount` DOUBLE NOT NULL,
  `date` DATETIME(3) NOT NULL,
  `paymentMethod` VARCHAR(64) NOT NULL,
  `notes` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_HouseholdSettlement_householdId` (`householdId`),
  KEY `idx_HouseholdSettlement_payerMemberId` (`payerMemberId`),
  KEY `idx_HouseholdSettlement_receiverMemberId` (`receiverMemberId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `HouseholdTransaction`;
CREATE TABLE `HouseholdTransaction` (
  `id` VARCHAR(191) NOT NULL,
  `householdId` VARCHAR(191) NOT NULL,
  `createdById` VARCHAR(191) NOT NULL,
  `type` VARCHAR(64) NOT NULL,
  `amount` DOUBLE NOT NULL,
  `categoryId` VARCHAR(191) NULL,
  `categoryName` LONGTEXT NOT NULL,
  `date` DATETIME(3) NOT NULL,
  `paymentMethod` VARCHAR(64) NOT NULL,
  `description` LONGTEXT NULL,
  `payeeMerchant` LONGTEXT NULL,
  `notes` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `billConsumerId` VARCHAR(191) NULL,
  `billDueDate` DATETIME(3) NULL,
  `billPeriod` LONGTEXT NULL,
  `billProvider` LONGTEXT NULL,
  `billReferenceNo` LONGTEXT NULL,
  `billType` LONGTEXT NULL,
  `isShared` TINYINT(1) NOT NULL,
  `paidByMemberId` VARCHAR(191) NULL,
  `paidByName` LONGTEXT NULL,
  `splitType` LONGTEXT NULL,
  `subcategory` LONGTEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_HouseholdTransaction_householdId` (`householdId`),
  KEY `idx_HouseholdTransaction_createdById` (`createdById`),
  KEY `idx_HouseholdTransaction_categoryId` (`categoryId`),
  KEY `idx_HouseholdTransaction_billConsumerId` (`billConsumerId`),
  KEY `idx_HouseholdTransaction_paidByMemberId` (`paidByMemberId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Invoice`;
CREATE TABLE `Invoice` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `customerId` VARCHAR(191) NOT NULL,
  `invoiceNumber` VARCHAR(191) NOT NULL,
  `invoiceDate` DATETIME(3) NOT NULL,
  `dueDate` DATETIME(3) NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `gstType` VARCHAR(64) NOT NULL,
  `isTaxInclusive` TINYINT(1) NOT NULL,
  `isGstInvoice` TINYINT(1) NOT NULL,
  `subtotal` DOUBLE NOT NULL,
  `discountTotal` DOUBLE NOT NULL,
  `taxTotal` DOUBLE NOT NULL,
  `cgstTotal` DOUBLE NOT NULL,
  `sgstTotal` DOUBLE NOT NULL,
  `igstTotal` DOUBLE NOT NULL,
  `rounding` DOUBLE NOT NULL,
  `total` DOUBLE NOT NULL,
  `paidAmount` DOUBLE NOT NULL,
  `balanceDue` DOUBLE NOT NULL,
  `customerName` LONGTEXT NOT NULL,
  `customerMobile` LONGTEXT NOT NULL,
  `customerGstin` LONGTEXT NULL,
  `customerBillingAddress` LONGTEXT NULL,
  `businessName` LONGTEXT NOT NULL,
  `businessGstin` LONGTEXT NULL,
  `businessAddress` LONGTEXT NULL,
  `notes` LONGTEXT NULL,
  `termsAndConditions` LONGTEXT NULL,
  `cancelledAt` DATETIME(3) NULL,
  `cancellationReason` LONGTEXT NULL,
  `cancelledBy` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `businessLogoUrl` LONGTEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Invoice_businessId` (`businessId`),
  KEY `idx_Invoice_customerId` (`customerId`),
  KEY `idx_Invoice_invoiceNumber` (`invoiceNumber`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `InvoiceItem`;
CREATE TABLE `InvoiceItem` (
  `id` VARCHAR(191) NOT NULL,
  `invoiceId` VARCHAR(191) NOT NULL,
  `description` LONGTEXT NOT NULL,
  `quantity` DOUBLE NOT NULL,
  `unit` VARCHAR(191) NOT NULL,
  `rate` DOUBLE NOT NULL,
  `discount` DOUBLE NOT NULL,
  `discountType` LONGTEXT NOT NULL,
  `taxRate` DOUBLE NOT NULL,
  `taxAmount` DOUBLE NOT NULL,
  `cgstRate` DOUBLE NOT NULL,
  `cgstAmount` DOUBLE NOT NULL,
  `sgstRate` DOUBLE NOT NULL,
  `sgstAmount` DOUBLE NOT NULL,
  `igstRate` DOUBLE NOT NULL,
  `igstAmount` DOUBLE NOT NULL,
  `lineTotal` DOUBLE NOT NULL,
  `productId` VARCHAR(191) NULL,
  `hsnCode` VARCHAR(191) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_InvoiceItem_invoiceId` (`invoiceId`),
  KEY `idx_InvoiceItem_unit` (`unit`),
  KEY `idx_InvoiceItem_productId` (`productId`),
  KEY `idx_InvoiceItem_hsnCode` (`hsnCode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `InvoiceSequence`;
CREATE TABLE `InvoiceSequence` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `prefix` LONGTEXT NOT NULL,
  `fiscalYear` VARCHAR(191) NOT NULL,
  `currentNumber` INT NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_InvoiceSequence_businessId` (`businessId`),
  KEY `idx_InvoiceSequence_fiscalYear` (`fiscalYear`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `KhataContact`;
CREATE TABLE `KhataContact` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `userId` VARCHAR(191) NULL,
  `name` LONGTEXT NOT NULL,
  `phone` VARCHAR(191) NULL,
  `email` VARCHAR(191) NULL,
  `notes` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `lastReminderSentAt` DATETIME(3) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_KhataContact_businessId` (`businessId`),
  KEY `idx_KhataContact_userId` (`userId`),
  KEY `idx_KhataContact_phone` (`phone`),
  KEY `idx_KhataContact_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `KhataRepayment`;
CREATE TABLE `KhataRepayment` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `userId` VARCHAR(191) NULL,
  `contactId` VARCHAR(191) NOT NULL,
  `transactionId` VARCHAR(191) NOT NULL,
  `amount` DOUBLE NOT NULL,
  `date` DATETIME(3) NOT NULL,
  `paymentMode` VARCHAR(64) NOT NULL,
  `notes` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `paymentDetails` LONGTEXT NULL,
  `paymentRef` LONGTEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_KhataRepayment_businessId` (`businessId`),
  KEY `idx_KhataRepayment_userId` (`userId`),
  KEY `idx_KhataRepayment_contactId` (`contactId`),
  KEY `idx_KhataRepayment_transactionId` (`transactionId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `KhataTransaction`;
CREATE TABLE `KhataTransaction` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `userId` VARCHAR(191) NULL,
  `contactId` VARCHAR(191) NOT NULL,
  `type` VARCHAR(64) NOT NULL,
  `amount` DOUBLE NOT NULL,
  `date` DATETIME(3) NOT NULL,
  `dueDate` DATETIME(3) NULL,
  `description` LONGTEXT NULL,
  `status` VARCHAR(64) NOT NULL,
  `settledAmount` DOUBLE NOT NULL,
  `balanceAmount` DOUBLE NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `paymentDetails` LONGTEXT NULL,
  `paymentMode` VARCHAR(64) NOT NULL,
  `paymentRef` LONGTEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_KhataTransaction_businessId` (`businessId`),
  KEY `idx_KhataTransaction_userId` (`userId`),
  KEY `idx_KhataTransaction_contactId` (`contactId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Ledger`;
CREATE TABLE `Ledger` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `code` VARCHAR(191) NULL,
  `groupId` VARCHAR(191) NOT NULL,
  `nature` VARCHAR(64) NOT NULL,
  `openingBalance` DOUBLE NOT NULL,
  `openingBalanceType` LONGTEXT NOT NULL,
  `fyCode` LONGTEXT NOT NULL,
  `isSystem` TINYINT(1) NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `notes` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Ledger_businessId` (`businessId`),
  KEY `idx_Ledger_code` (`code`),
  KEY `idx_Ledger_groupId` (`groupId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `LedgerBalance`;
CREATE TABLE `LedgerBalance` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `ledgerId` VARCHAR(191) NOT NULL,
  `fyCode` LONGTEXT NOT NULL,
  `openingDr` DOUBLE NOT NULL,
  `openingCr` DOUBLE NOT NULL,
  `totalDr` DOUBLE NOT NULL,
  `totalCr` DOUBLE NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_LedgerBalance_businessId` (`businessId`),
  KEY `idx_LedgerBalance_ledgerId` (`ledgerId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Payment`;
CREATE TABLE `Payment` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `invoiceId` VARCHAR(191) NOT NULL,
  `customerId` VARCHAR(191) NOT NULL,
  `amount` DOUBLE NOT NULL,
  `paymentDate` DATETIME(3) NOT NULL,
  `paymentMethod` VARCHAR(64) NOT NULL,
  `referenceNumber` LONGTEXT NULL,
  `notes` LONGTEXT NULL,
  `idempotencyKey` VARCHAR(191) NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Payment_businessId` (`businessId`),
  KEY `idx_Payment_invoiceId` (`invoiceId`),
  KEY `idx_Payment_customerId` (`customerId`),
  KEY `idx_Payment_idempotencyKey` (`idempotencyKey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Permission`;
CREATE TABLE `Permission` (
  `id` VARCHAR(191) NOT NULL,
  `code` VARCHAR(191) NOT NULL,
  `module` LONGTEXT NOT NULL,
  `description` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Permission_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `PlatformAuditLog`;
CREATE TABLE `PlatformAuditLog` (
  `id` VARCHAR(191) NOT NULL,
  `adminId` VARCHAR(191) NOT NULL,
  `adminEmail` LONGTEXT NOT NULL,
  `adminName` LONGTEXT NOT NULL,
  `action` LONGTEXT NOT NULL,
  `targetType` LONGTEXT NOT NULL,
  `targetId` VARCHAR(191) NULL,
  `targetName` LONGTEXT NULL,
  `reason` LONGTEXT NULL,
  `outcome` LONGTEXT NOT NULL,
  `metadata` JSON NULL,
  `ipAddress` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_PlatformAuditLog_adminId` (`adminId`),
  KEY `idx_PlatformAuditLog_targetId` (`targetId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `PlatformSetting`;
CREATE TABLE `PlatformSetting` (
  `id` VARCHAR(191) NOT NULL,
  `key` VARCHAR(191) NOT NULL,
  `value` LONGTEXT NOT NULL,
  `category` VARCHAR(191) NOT NULL,
  `description` LONGTEXT NULL,
  `isSecret` TINYINT(1) NOT NULL,
  `updatedBy` LONGTEXT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_PlatformSetting_key` (`key`),
  KEY `idx_PlatformSetting_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Product`;
CREATE TABLE `Product` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `sku` VARCHAR(191) NOT NULL,
  `barcode` VARCHAR(191) NULL,
  `category` VARCHAR(191) NOT NULL,
  `unit` VARCHAR(191) NOT NULL,
  `purchasePrice` DOUBLE NOT NULL,
  `sellingPrice` DOUBLE NOT NULL,
  `taxRate` DOUBLE NOT NULL,
  `currentStock` DOUBLE NOT NULL,
  `openingStock` DOUBLE NOT NULL,
  `lowStockAlert` DOUBLE NOT NULL,
  `description` LONGTEXT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `hsnCode` VARCHAR(191) NULL,
  `imageUrl` LONGTEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Product_businessId` (`businessId`),
  KEY `idx_Product_sku` (`sku`),
  KEY `idx_Product_barcode` (`barcode`),
  KEY `idx_Product_category` (`category`),
  KEY `idx_Product_unit` (`unit`),
  KEY `idx_Product_hsnCode` (`hsnCode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Purchase`;
CREATE TABLE `Purchase` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `supplierId` VARCHAR(191) NOT NULL,
  `purchaseNumber` VARCHAR(191) NOT NULL,
  `supplierInvoiceNumber` LONGTEXT NULL,
  `purchaseDate` DATETIME(3) NOT NULL,
  `dueDate` DATETIME(3) NULL,
  `status` VARCHAR(64) NOT NULL,
  `subtotal` DOUBLE NOT NULL,
  `discountTotal` DOUBLE NOT NULL,
  `taxTotal` DOUBLE NOT NULL,
  `total` DOUBLE NOT NULL,
  `paidAmount` DOUBLE NOT NULL,
  `balanceDue` DOUBLE NOT NULL,
  `notes` LONGTEXT NULL,
  `receivedAt` DATETIME(3) NULL,
  `receivedBy` LONGTEXT NULL,
  `cancelledAt` DATETIME(3) NULL,
  `cancelledBy` LONGTEXT NULL,
  `cancellationReason` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `cgstTotal` DOUBLE NOT NULL,
  `sgstTotal` DOUBLE NOT NULL,
  `igstTotal` DOUBLE NOT NULL,
  `itcEligibility` LONGTEXT NOT NULL,
  `placeOfSupply` LONGTEXT NULL,
  `documentUrl` LONGTEXT NULL,
  `ocrData` JSON NULL,
  `scannedBillUrl` LONGTEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Purchase_businessId` (`businessId`),
  KEY `idx_Purchase_supplierId` (`supplierId`),
  KEY `idx_Purchase_purchaseNumber` (`purchaseNumber`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `PurchaseItem`;
CREATE TABLE `PurchaseItem` (
  `id` VARCHAR(191) NOT NULL,
  `purchaseId` VARCHAR(191) NOT NULL,
  `productId` VARCHAR(191) NULL,
  `description` LONGTEXT NOT NULL,
  `quantity` DOUBLE NOT NULL,
  `unit` VARCHAR(191) NOT NULL,
  `purchaseRate` DOUBLE NOT NULL,
  `discount` DOUBLE NOT NULL,
  `taxRate` DOUBLE NOT NULL,
  `taxAmount` DOUBLE NOT NULL,
  `lineTotal` DOUBLE NOT NULL,
  `hsnCode` VARCHAR(191) NULL,
  `cgstRate` DOUBLE NOT NULL,
  `cgstAmount` DOUBLE NOT NULL,
  `sgstRate` DOUBLE NOT NULL,
  `sgstAmount` DOUBLE NOT NULL,
  `igstRate` DOUBLE NOT NULL,
  `igstAmount` DOUBLE NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_PurchaseItem_purchaseId` (`purchaseId`),
  KEY `idx_PurchaseItem_productId` (`productId`),
  KEY `idx_PurchaseItem_unit` (`unit`),
  KEY `idx_PurchaseItem_hsnCode` (`hsnCode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `PurchaseSequence`;
CREATE TABLE `PurchaseSequence` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `prefix` LONGTEXT NOT NULL,
  `fiscalYear` VARCHAR(191) NOT NULL,
  `currentNumber` INT NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_PurchaseSequence_businessId` (`businessId`),
  KEY `idx_PurchaseSequence_fiscalYear` (`fiscalYear`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Quotation`;
CREATE TABLE `Quotation` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `customerId` VARCHAR(191) NOT NULL,
  `quotationNumber` VARCHAR(191) NOT NULL,
  `quotationDate` DATETIME(3) NOT NULL,
  `validUntil` DATETIME(3) NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `gstType` VARCHAR(64) NOT NULL,
  `isTaxInclusive` TINYINT(1) NOT NULL,
  `isGstInvoice` TINYINT(1) NOT NULL,
  `subtotal` DOUBLE NOT NULL,
  `discountTotal` DOUBLE NOT NULL,
  `taxTotal` DOUBLE NOT NULL,
  `cgstTotal` DOUBLE NOT NULL,
  `sgstTotal` DOUBLE NOT NULL,
  `igstTotal` DOUBLE NOT NULL,
  `rounding` DOUBLE NOT NULL,
  `total` DOUBLE NOT NULL,
  `customerName` LONGTEXT NOT NULL,
  `customerMobile` LONGTEXT NOT NULL,
  `customerGstin` LONGTEXT NULL,
  `customerBillingAddress` LONGTEXT NULL,
  `businessName` LONGTEXT NOT NULL,
  `businessGstin` LONGTEXT NULL,
  `businessAddress` LONGTEXT NULL,
  `businessLogoUrl` LONGTEXT NULL,
  `notes` LONGTEXT NULL,
  `termsAndConditions` LONGTEXT NULL,
  `convertedInvoiceId` VARCHAR(191) NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Quotation_businessId` (`businessId`),
  KEY `idx_Quotation_customerId` (`customerId`),
  KEY `idx_Quotation_quotationNumber` (`quotationNumber`),
  KEY `idx_Quotation_convertedInvoiceId` (`convertedInvoiceId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `QuotationItem`;
CREATE TABLE `QuotationItem` (
  `id` VARCHAR(191) NOT NULL,
  `quotationId` VARCHAR(191) NOT NULL,
  `productId` VARCHAR(191) NULL,
  `hsnCode` VARCHAR(191) NULL,
  `description` LONGTEXT NOT NULL,
  `quantity` DOUBLE NOT NULL,
  `unit` VARCHAR(191) NOT NULL,
  `rate` DOUBLE NOT NULL,
  `discount` DOUBLE NOT NULL,
  `discountType` LONGTEXT NOT NULL,
  `taxRate` DOUBLE NOT NULL,
  `taxAmount` DOUBLE NOT NULL,
  `cgstRate` DOUBLE NOT NULL,
  `cgstAmount` DOUBLE NOT NULL,
  `sgstRate` DOUBLE NOT NULL,
  `sgstAmount` DOUBLE NOT NULL,
  `igstRate` DOUBLE NOT NULL,
  `igstAmount` DOUBLE NOT NULL,
  `lineTotal` DOUBLE NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_QuotationItem_quotationId` (`quotationId`),
  KEY `idx_QuotationItem_productId` (`productId`),
  KEY `idx_QuotationItem_hsnCode` (`hsnCode`),
  KEY `idx_QuotationItem_unit` (`unit`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `QuotationSequence`;
CREATE TABLE `QuotationSequence` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `prefix` LONGTEXT NOT NULL,
  `fiscalYear` VARCHAR(191) NOT NULL,
  `currentNumber` INT NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_QuotationSequence_businessId` (`businessId`),
  KEY `idx_QuotationSequence_fiscalYear` (`fiscalYear`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Role`;
CREATE TABLE `Role` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NULL,
  `key` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `description` LONGTEXT NULL,
  `isSystem` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Role_businessId` (`businessId`),
  KEY `idx_Role_key` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `RolePermission`;
CREATE TABLE `RolePermission` (
  `id` VARCHAR(191) NOT NULL,
  `roleId` VARCHAR(191) NOT NULL,
  `permissionId` VARCHAR(191) NOT NULL,
  `allowed` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_RolePermission_roleId` (`roleId`),
  KEY `idx_RolePermission_permissionId` (`permissionId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Session`;
CREATE TABLE `Session` (
  `id` VARCHAR(191) NOT NULL,
  `sessionToken` VARCHAR(191) NOT NULL,
  `userId` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NULL,
  `expiresAt` DATETIME(3) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `branchId` VARCHAR(191) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Session_sessionToken` (`sessionToken`),
  KEY `idx_Session_userId` (`userId`),
  KEY `idx_Session_businessId` (`businessId`),
  KEY `idx_Session_branchId` (`branchId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `StockMovement`;
CREATE TABLE `StockMovement` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `productId` VARCHAR(191) NOT NULL,
  `type` VARCHAR(64) NOT NULL,
  `quantity` DOUBLE NOT NULL,
  `previousStock` DOUBLE NOT NULL,
  `newStock` DOUBLE NOT NULL,
  `sourceDocumentType` LONGTEXT NULL,
  `sourceDocumentId` VARCHAR(191) NULL,
  `reason` LONGTEXT NULL,
  `actorName` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_StockMovement_businessId` (`businessId`),
  KEY `idx_StockMovement_productId` (`productId`),
  KEY `idx_StockMovement_sourceDocumentId` (`sourceDocumentId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Subscription`;
CREATE TABLE `Subscription` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `plan` VARCHAR(64) NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `startDate` DATETIME(3) NOT NULL,
  `endDate` DATETIME(3) NULL,
  `trialDaysRemaining` INT NOT NULL,
  `monthlyPrice` DOUBLE NOT NULL,
  `maxMonthlyInvoices` INT NOT NULL,
  `maxCounters` INT NOT NULL,
  `maxBranches` INT NOT NULL,
  `maxStaffSeats` INT NOT NULL,
  `whatsAppQuota` INT NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Subscription_businessId` (`businessId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `SubscriptionPayment`;
CREATE TABLE `SubscriptionPayment` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `subscriptionId` VARCHAR(191) NULL,
  `amount` DOUBLE NOT NULL,
  `currency` VARCHAR(191) NOT NULL,
  `plan` VARCHAR(64) NOT NULL,
  `status` LONGTEXT NOT NULL,
  `gateway` LONGTEXT NOT NULL,
  `gatewayPaymentId` VARCHAR(191) NULL,
  `gatewayOrderId` VARCHAR(191) NULL,
  `idempotencyKey` VARCHAR(191) NULL,
  `notes` LONGTEXT NULL,
  `billingPeriod` LONGTEXT NOT NULL,
  `paidAt` DATETIME(3) NULL,
  `refundedAt` DATETIME(3) NULL,
  `refundAmount` DOUBLE NULL,
  `reconciledBy` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `discountAmount` DOUBLE NULL,
  `discountCode` LONGTEXT NULL,
  `originalAmount` DOUBLE NULL,
  PRIMARY KEY (`id`),
  KEY `idx_SubscriptionPayment_businessId` (`businessId`),
  KEY `idx_SubscriptionPayment_subscriptionId` (`subscriptionId`),
  KEY `idx_SubscriptionPayment_currency` (`currency`),
  KEY `idx_SubscriptionPayment_gatewayPaymentId` (`gatewayPaymentId`),
  KEY `idx_SubscriptionPayment_gatewayOrderId` (`gatewayOrderId`),
  KEY `idx_SubscriptionPayment_idempotencyKey` (`idempotencyKey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `SubscriptionPlanPricing`;
CREATE TABLE `SubscriptionPlanPricing` (
  `id` VARCHAR(191) NOT NULL,
  `planKey` LONGTEXT NOT NULL,
  `interval` LONGTEXT NOT NULL,
  `durationMonths` INT NOT NULL,
  `price` DOUBLE NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `updatedBy` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Supplier`;
CREATE TABLE `Supplier` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `phone` VARCHAR(191) NOT NULL,
  `email` VARCHAR(191) NULL,
  `address` LONGTEXT NULL,
  `gstin` VARCHAR(191) NULL,
  `openingBalance` DOUBLE NOT NULL,
  `notes` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Supplier_businessId` (`businessId`),
  KEY `idx_Supplier_phone` (`phone`),
  KEY `idx_Supplier_email` (`email`),
  KEY `idx_Supplier_gstin` (`gstin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `SupplierPayment`;
CREATE TABLE `SupplierPayment` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `purchaseId` VARCHAR(191) NOT NULL,
  `supplierId` VARCHAR(191) NOT NULL,
  `amount` DOUBLE NOT NULL,
  `paymentDate` DATETIME(3) NOT NULL,
  `paymentMethod` VARCHAR(64) NOT NULL,
  `referenceNumber` LONGTEXT NULL,
  `notes` LONGTEXT NULL,
  `idempotencyKey` VARCHAR(191) NULL,
  `recordedBy` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_SupplierPayment_businessId` (`businessId`),
  KEY `idx_SupplierPayment_purchaseId` (`purchaseId`),
  KEY `idx_SupplierPayment_supplierId` (`supplierId`),
  KEY `idx_SupplierPayment_idempotencyKey` (`idempotencyKey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `User`;
CREATE TABLE `User` (
  `id` VARCHAR(191) NOT NULL,
  `email` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `phone` VARCHAR(191) NULL,
  `passwordHash` LONGTEXT NOT NULL,
  `platformRole` VARCHAR(64) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `isDemo` TINYINT(1) NOT NULL,
  `isSuspended` TINYINT(1) NOT NULL,
  `suspendedReason` LONGTEXT NULL,
  `avatarUrl` LONGTEXT NULL,
  `googleId` VARCHAR(191) NULL,
  `preferredLanguage` VARCHAR(191) NOT NULL,
  `upiBeneficiaryName` LONGTEXT NULL,
  `upiId` VARCHAR(191) NULL,
  `upiQrImageUrl` LONGTEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_User_email` (`email`),
  KEY `idx_User_phone` (`phone`),
  KEY `idx_User_googleId` (`googleId`),
  KEY `idx_User_preferredLanguage` (`preferredLanguage`),
  KEY `idx_User_upiId` (`upiId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `Voucher`;
CREATE TABLE `Voucher` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `branchId` VARCHAR(191) NULL,
  `fyCode` LONGTEXT NOT NULL,
  `voucherType` VARCHAR(64) NOT NULL,
  `voucherNumber` LONGTEXT NOT NULL,
  `voucherDate` DATE NOT NULL,
  `narration` LONGTEXT NULL,
  `totalAmount` DOUBLE NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `referenceType` LONGTEXT NULL,
  `referenceId` VARCHAR(191) NULL,
  `postedAt` DATETIME(3) NULL,
  `postedBy` LONGTEXT NULL,
  `cancelledAt` DATETIME(3) NULL,
  `cancelledBy` LONGTEXT NULL,
  `cancelReason` LONGTEXT NULL,
  `reversalOfId` VARCHAR(191) NULL,
  `createdBy` LONGTEXT NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_Voucher_businessId` (`businessId`),
  KEY `idx_Voucher_branchId` (`branchId`),
  KEY `idx_Voucher_referenceId` (`referenceId`),
  KEY `idx_Voucher_reversalOfId` (`reversalOfId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `VoucherEntry`;
CREATE TABLE `VoucherEntry` (
  `id` VARCHAR(191) NOT NULL,
  `voucherId` VARCHAR(191) NOT NULL,
  `ledgerId` VARCHAR(191) NOT NULL,
  `debitAmount` DOUBLE NOT NULL,
  `creditAmount` DOUBLE NOT NULL,
  `narration` LONGTEXT NULL,
  `sortOrder` INT NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_VoucherEntry_voucherId` (`voucherId`),
  KEY `idx_VoucherEntry_ledgerId` (`ledgerId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `WhatsAppConfig`;
CREATE TABLE `WhatsAppConfig` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `phoneNumberId` VARCHAR(191) NULL,
  `wabaId` VARCHAR(191) NULL,
  `accessToken` LONGTEXT NULL,
  `webhookVerifyToken` LONGTEXT NULL,
  `businessDisplayName` LONGTEXT NULL,
  `autoRemindersEnabled` TINYINT(1) NOT NULL,
  `reminderDaysBeforeDue` INT NOT NULL,
  `reminderOnDueDate` TINYINT(1) NOT NULL,
  `reminderDaysAfterDue` INT NOT NULL,
  `quietHoursStart` INT NOT NULL,
  `quietHoursEnd` INT NOT NULL,
  `isPaused` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_WhatsAppConfig_businessId` (`businessId`),
  KEY `idx_WhatsAppConfig_phoneNumberId` (`phoneNumberId`),
  KEY `idx_WhatsAppConfig_wabaId` (`wabaId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `WhatsAppMessageLog`;
CREATE TABLE `WhatsAppMessageLog` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `customerId` VARCHAR(191) NULL,
  `invoiceId` VARCHAR(191) NULL,
  `recipientPhone` LONGTEXT NOT NULL,
  `recipientName` LONGTEXT NULL,
  `messageType` VARCHAR(64) NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `providerMessageId` VARCHAR(191) NULL,
  `contentSummary` LONGTEXT NOT NULL,
  `idempotencyKey` VARCHAR(191) NULL,
  `errorMessage` LONGTEXT NULL,
  `sentAt` DATETIME(3) NOT NULL,
  `deliveredAt` DATETIME(3) NULL,
  `readAt` DATETIME(3) NULL,
  `actor` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_WhatsAppMessageLog_businessId` (`businessId`),
  KEY `idx_WhatsAppMessageLog_customerId` (`customerId`),
  KEY `idx_WhatsAppMessageLog_invoiceId` (`invoiceId`),
  KEY `idx_WhatsAppMessageLog_providerMessageId` (`providerMessageId`),
  KEY `idx_WhatsAppMessageLog_idempotencyKey` (`idempotencyKey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `_prisma_migrations`;
CREATE TABLE `_prisma_migrations` (
  `id` VARCHAR(191) NOT NULL,
  `checksum` LONGTEXT NOT NULL,
  `finished_at` DATETIME(3) NULL,
  `migration_name` LONGTEXT NOT NULL,
  `logs` LONGTEXT NULL,
  `rolled_back_at` DATETIME(3) NULL,
  `started_at` DATETIME(3) NOT NULL,
  `applied_steps_count` INT NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `KhCategory` (
  `id` VARCHAR(191) NOT NULL,
  `slug` VARCHAR(191) NOT NULL,
  `nameEn` LONGTEXT NOT NULL,
  `nameHi` LONGTEXT NOT NULL,
  `descriptionEn` LONGTEXT NULL,
  `descriptionHi` LONGTEXT NULL,
  `icon` LONGTEXT NULL,
  `imageUrl` LONGTEXT NULL,
  `displayOrder` INT NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `articleCount` INT NOT NULL,
  `questionCount` INT NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `KhSubcategory` (
  `id` VARCHAR(191) NOT NULL,
  `categoryId` VARCHAR(191) NOT NULL,
  `slug` VARCHAR(191) NOT NULL,
  `nameEn` LONGTEXT NOT NULL,
  `nameHi` LONGTEXT NOT NULL,
  `descriptionEn` LONGTEXT NULL,
  `descriptionHi` LONGTEXT NULL,
  `displayOrder` INT NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `KhQuestion` (
  `id` VARCHAR(191) NOT NULL,
  `slug` VARCHAR(191) NOT NULL,
  `categoryId` VARCHAR(191) NOT NULL,
  `subcategoryId` VARCHAR(191) NULL,
  `language` VARCHAR(64) NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `titleEn` LONGTEXT NOT NULL,
  `titleHi` LONGTEXT NOT NULL,
  `shortAnswerEn` LONGTEXT NOT NULL,
  `shortAnswerHi` LONGTEXT NOT NULL,
  `detailedAnswerEn` LONGTEXT NULL,
  `detailedAnswerHi` LONGTEXT NULL,
  `simpleExplanationEn` LONGTEXT NULL,
  `simpleExplanationHi` LONGTEXT NULL,
  `practicalExampleEn` LONGTEXT NULL,
  `practicalExampleHi` LONGTEXT NULL,
  `importantPointsEn` LONGTEXT NULL,
  `importantPointsHi` LONGTEXT NULL,
  `referencesEn` LONGTEXT NULL,
  `referencesHi` LONGTEXT NULL,
  `viewCount` INT NOT NULL,
  `helpfulCount` INT NOT NULL,
  `notHelpfulCount` INT NOT NULL,
  `displayOrder` INT NOT NULL,
  `isFeatured` TINYINT(1) NOT NULL,
  `publishedAt` DATETIME(3) NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `KhArticle` (
  `id` VARCHAR(191) NOT NULL,
  `slug` VARCHAR(191) NOT NULL,
  `categoryId` VARCHAR(191) NOT NULL,
  `subcategoryId` VARCHAR(191) NULL,
  `language` VARCHAR(64) NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `titleEn` LONGTEXT NOT NULL,
  `titleHi` LONGTEXT NOT NULL,
  `summaryEn` LONGTEXT NOT NULL,
  `summaryHi` LONGTEXT NOT NULL,
  `contentEn` LONGTEXT NOT NULL,
  `contentHi` LONGTEXT NOT NULL,
  `featuredImage` LONGTEXT NULL,
  `readingTimeMinutes` INT NOT NULL,
  `authorName` LONGTEXT NULL,
  `reviewerName` LONGTEXT NULL,
  `seoTitleEn` LONGTEXT NULL,
  `seoTitleHi` LONGTEXT NULL,
  `seoDescriptionEn` LONGTEXT NULL,
  `seoDescriptionHi` LONGTEXT NULL,
  `canonicalUrl` LONGTEXT NULL,
  `viewCount` INT NOT NULL,
  `helpfulCount` INT NOT NULL,
  `notHelpfulCount` INT NOT NULL,
  `displayOrder` INT NOT NULL,
  `isFeatured` TINYINT(1) NOT NULL,
  `publishedAt` DATETIME(3) NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `KhTag` (
  `id` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `KhContentTag` (
  `id` VARCHAR(191) NOT NULL,
  `tagId` VARCHAR(191) NOT NULL,
  `questionId` VARCHAR(191) NULL,
  `articleId` VARCHAR(191) NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `KhSubmission` (
  `id` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NULL,
  `email` VARCHAR(191) NULL,
  `question` LONGTEXT NOT NULL,
  `categoryId` VARCHAR(191) NULL,
  `preferredLang` LONGTEXT NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `adminNotes` LONGTEXT NULL,
  `convertedQuestionId` VARCHAR(191) NULL,
  `ipHash` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `KhFeedback` (
  `id` VARCHAR(191) NOT NULL,
  `questionId` VARCHAR(191) NULL,
  `articleId` VARCHAR(191) NULL,
  `isHelpful` TINYINT(1) NOT NULL,
  `feedbackText` LONGTEXT NULL,
  `ipHash` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `KhBookmark` (
  `id` VARCHAR(191) NOT NULL,
  `userId` VARCHAR(191) NOT NULL,
  `questionId` VARCHAR(191) NULL,
  `articleId` VARCHAR(191) NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `RestaurantConfig` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `subcategory` LONGTEXT NOT NULL,
  `enableGst` TINYINT(1) NOT NULL,
  `defaultGstRate` DOUBLE NOT NULL,
  `isTaxInclusive` TINYINT(1) NOT NULL,
  `enableServiceCharge` TINYINT(1) NOT NULL,
  `serviceChargePercent` DOUBLE NOT NULL,
  `enablePackagingCharge` TINYINT(1) NOT NULL,
  `defaultPackagingCharge` DOUBLE NOT NULL,
  `qrOrderingEnabled` TINYINT(1) NOT NULL,
  `qrRequireLogin` TINYINT(1) NOT NULL,
  `qrPaymentMode` LONGTEXT NOT NULL,
  `qrMenuVisible` TINYINT(1) NOT NULL,
  `autoPrintKot` TINYINT(1) NOT NULL,
  `kotPrefix` LONGTEXT NOT NULL,
  `orderPrefix` LONGTEXT NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `RestaurantFloor` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `branchId` VARCHAR(191) NULL,
  `name` LONGTEXT NOT NULL,
  `sortOrder` INT NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `RestaurantTable` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `branchId` VARCHAR(191) NULL,
  `floorId` VARCHAR(191) NULL,
  `tableNumber` LONGTEXT NOT NULL,
  `name` LONGTEXT NULL,
  `capacity` INT NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `assignedWaiterId` VARCHAR(191) NULL,
  `assignedWaiterName` LONGTEXT NULL,
  `qrToken` LONGTEXT NOT NULL,
  `posX` INT NOT NULL,
  `posY` INT NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `KitchenStation` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `branchId` VARCHAR(191) NULL,
  `name` LONGTEXT NOT NULL,
  `printerName` LONGTEXT NULL,
  `isDefault` TINYINT(1) NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `MenuCategory` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `description` LONGTEXT NULL,
  `sortOrder` INT NOT NULL,
  `kitchenStationId` VARCHAR(191) NULL,
  `isActive` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `MenuItem` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `categoryId` VARCHAR(191) NULL,
  `kitchenStationId` VARCHAR(191) NULL,
  `name` LONGTEXT NOT NULL,
  `shortCode` LONGTEXT NULL,
  `description` LONGTEXT NULL,
  `imageUrl` LONGTEXT NULL,
  `dietaryType` VARCHAR(64) NOT NULL,
  `sellingPrice` DOUBLE NOT NULL,
  `costPrice` DOUBLE NOT NULL,
  `taxRate` DOUBLE NOT NULL,
  `hsnCode` VARCHAR(191) NULL,
  `isAvailable` TINYINT(1) NOT NULL,
  `isOutOfStock` TINYINT(1) NOT NULL,
  `isCombo` TINYINT(1) NOT NULL,
  `seasonalPrice` DOUBLE NULL,
  `seasonalStart` DATETIME(3) NULL,
  `seasonalEnd` DATETIME(3) NULL,
  `variants` JSON NULL,
  `addons` JSON NULL,
  `comboItems` JSON NULL,
  `specialInstructionsAllowed` TINYINT(1) NOT NULL,
  `sortOrder` INT NOT NULL,
  `isActive` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `RawMaterial` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `name` LONGTEXT NOT NULL,
  `sku` VARCHAR(191) NULL,
  `category` VARCHAR(191) NOT NULL,
  `baseUnit` LONGTEXT NOT NULL,
  `displayUnit` LONGTEXT NOT NULL,
  `conversionFactor` DOUBLE NOT NULL,
  `currentStock` DOUBLE NOT NULL,
  `lowStockAlert` DOUBLE NOT NULL,
  `costPerBaseUnit` DOUBLE NOT NULL,
  `expiryDate` DATETIME(3) NULL,
  `supplierId` VARCHAR(191) NULL,
  `isActive` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `RawMaterialBranchStock` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `branchId` VARCHAR(191) NOT NULL,
  `rawMaterialId` VARCHAR(191) NOT NULL,
  `currentStock` DOUBLE NOT NULL,
  `lowStockAlert` DOUBLE NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `RawMaterialMovement` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `branchId` VARCHAR(191) NULL,
  `rawMaterialId` VARCHAR(191) NOT NULL,
  `type` VARCHAR(64) NOT NULL,
  `quantity` DOUBLE NOT NULL,
  `previousStock` DOUBLE NOT NULL,
  `newStock` DOUBLE NOT NULL,
  `sourceOrderId` VARCHAR(191) NULL,
  `sourceOrderItemId` VARCHAR(191) NULL,
  `reason` LONGTEXT NULL,
  `actorName` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `MenuRecipeItem` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `menuItemId` VARCHAR(191) NOT NULL,
  `variantName` LONGTEXT NULL,
  `rawMaterialId` VARCHAR(191) NOT NULL,
  `quantityRequired` DOUBLE NOT NULL,
  `unit` VARCHAR(191) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `RestaurantOrder` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `branchId` VARCHAR(191) NULL,
  `orderNumber` VARCHAR(191) NOT NULL,
  `orderType` VARCHAR(64) NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `tableId` VARCHAR(191) NULL,
  `mergedTableIds` JSON NOT NULL,
  `waiterId` VARCHAR(191) NULL,
  `waiterName` LONGTEXT NULL,
  `customerId` VARCHAR(191) NULL,
  `customerName` LONGTEXT NULL,
  `customerMobile` LONGTEXT NULL,
  `guestCount` INT NOT NULL,
  `subtotal` DOUBLE NOT NULL,
  `discountAmount` DOUBLE NOT NULL,
  `discountType` LONGTEXT NOT NULL,
  `serviceCharge` DOUBLE NOT NULL,
  `packagingCharge` DOUBLE NOT NULL,
  `taxTotal` DOUBLE NOT NULL,
  `cgstTotal` DOUBLE NOT NULL,
  `sgstTotal` DOUBLE NOT NULL,
  `igstTotal` DOUBLE NOT NULL,
  `total` DOUBLE NOT NULL,
  `paidAmount` DOUBLE NOT NULL,
  `balanceDue` DOUBLE NOT NULL,
  `paymentMethod` LONGTEXT NULL,
  `paymentSplits` JSON NULL,
  `invoiceId` VARCHAR(191) NULL,
  `notes` LONGTEXT NULL,
  `isPriority` TINYINT(1) NOT NULL,
  `isQrOrder` TINYINT(1) NOT NULL,
  `qrPaymentPreference` LONGTEXT NULL,
  `inventoryDeducted` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  `completedAt` DATETIME(3) NULL,
  `cancelledAt` DATETIME(3) NULL,
  `cancelReason` LONGTEXT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `RestaurantOrderItem` (
  `id` VARCHAR(191) NOT NULL,
  `orderId` VARCHAR(191) NOT NULL,
  `menuItemId` VARCHAR(191) NULL,
  `name` LONGTEXT NOT NULL,
  `variantName` LONGTEXT NULL,
  `addons` JSON NULL,
  `quantity` DOUBLE NOT NULL,
  `unitPrice` DOUBLE NOT NULL,
  `addonsTotal` DOUBLE NOT NULL,
  `taxRate` DOUBLE NOT NULL,
  `taxAmount` DOUBLE NOT NULL,
  `lineTotal` DOUBLE NOT NULL,
  `specialInstructions` LONGTEXT NULL,
  `kitchenStationId` VARCHAR(191) NULL,
  `kotNumber` LONGTEXT NULL,
  `kotStatus` VARCHAR(64) NOT NULL,
  `kotSentAt` DATETIME(3) NULL,
  `readyAt` DATETIME(3) NULL,
  `servedAt` DATETIME(3) NULL,
  `isCancelled` TINYINT(1) NOT NULL,
  `cancelReason` LONGTEXT NULL,
  `inventoryDeducted` TINYINT(1) NOT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `Reservation` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `branchId` VARCHAR(191) NULL,
  `tableId` VARCHAR(191) NULL,
  `customerName` LONGTEXT NOT NULL,
  `customerMobile` LONGTEXT NOT NULL,
  `customerEmail` LONGTEXT NULL,
  `reservationDate` DATETIME(3) NOT NULL,
  `timeSlot` LONGTEXT NOT NULL,
  `guestCount` INT NOT NULL,
  `status` VARCHAR(64) NOT NULL,
  `notes` LONGTEXT NULL,
  `createdAt` DATETIME(3) NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `RestaurantCustomerProfile` (
  `id` VARCHAR(191) NOT NULL,
  `businessId` VARCHAR(191) NOT NULL,
  `customerId` VARCHAR(191) NOT NULL,
  `loyaltyPoints` INT NOT NULL,
  `membershipTier` LONGTEXT NOT NULL,
  `preferences` LONGTEXT NULL,
  `lastFeedback` LONGTEXT NULL,
  `lastRating` INT NULL,
  `totalOrders` INT NOT NULL,
  `totalSpent` DOUBLE NOT NULL,
  `updatedAt` DATETIME(3) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;