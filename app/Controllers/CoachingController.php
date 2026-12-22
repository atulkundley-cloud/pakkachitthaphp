<?php
declare(strict_types=1);

class CoachingController
{
    public static function dashboard(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];

        $students = Database::fetchAll("SELECT * FROM `CoachingStudent` WHERE businessId = ? AND isActive = 1", [$bizId]);
        $courses = Database::fetchAll("SELECT * FROM `CoachingCourse` WHERE businessId = ? AND isActive = 1", [$bizId]);
        $batches = Database::fetchAll("SELECT * FROM `CoachingBatch` WHERE businessId = ? AND isActive = 1", [$bizId]);
        $faculty = Database::fetchAll("SELECT * FROM `CoachingFaculty` WHERE businessId = ? AND isActive = 1", [$bizId]);
        $fees = Database::fetchAll("SELECT * FROM `CoachingFeeRecord` WHERE businessId = ?", [$bizId]);
        $exams = Database::fetchAll("SELECT * FROM `CoachingExam` WHERE businessId = ? ORDER BY examDate ASC", [$bizId]);

        $today = gmdate('Y-m-d');
        $monthPrefix = gmdate('Y-m');
        $monthStart = $monthPrefix . '-01 00:00:00.000';

        $activeStudents = count(array_filter($students, fn($s) => strtoupper((string)$s['status']) === 'ACTIVE'));
        $newAdmissions = count(array_filter($students, fn($s) => substr((string)($s['admissionDate'] ?? ''), 0, 7) === $monthPrefix));

        $todayAtt = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `CoachingAttendance` WHERE businessId = ? AND attendanceDate = ? AND status = 'PRESENT'",
            [$bizId, $today]
        );

        $pendingFees = 0.0;
        $monthlyCollection = 0.0;
        foreach ($fees as $f) {
            $pendingFees += max(0.0, (float)($f['balanceDue'] ?? 0));
            if (!empty($f['paidAt']) && (string)$f['paidAt'] >= $monthStart) {
                $monthlyCollection += (float)($f['paidAmount'] ?? 0);
            }
        }

        $upcomingExams = array_values(array_filter($exams, fn($e) => substr((string)($e['examDate'] ?? ''), 0, 10) >= $today));

        Helpers::jsonResponse([
            'success' => true,
            'summary' => [
                'totalStudents' => count($students),
                'activeStudents' => $activeStudents,
                'newAdmissions' => $newAdmissions,
                'totalCourses' => count($courses),
                'activeBatches' => count($batches),
                'todaysClasses' => count($batches),
                'totalFaculty' => count($faculty),
                'todaysAttendance' => $todayAtt,
                'pendingFees' => round($pendingFees, 2),
                'monthlyFeeCollection' => round($monthlyCollection, 2),
                'upcomingExaminations' => count($upcomingExams),
            ],
            'upcomingExams' => array_slice($upcomingExams, 0, 5),
        ]);
    }

    public static function listCourses(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `CoachingCourse` WHERE businessId = ? AND isActive = 1 ORDER BY createdAt DESC", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'courses' => $rows]);
    }

    public static function saveCourse(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') Helpers::errorResponse('Course name is required.', 400);
        $now = Database::now();
        $data = [
            'name' => $name,
            'code' => $body['code'] ?? null,
            'durationText' => $body['durationText'] ?? null,
            'courseFee' => round((float)($body['courseFee'] ?? 0), 2),
            'registrationFee' => round((float)($body['registrationFee'] ?? 0), 2),
            'description' => $body['description'] ?? null,
            'syllabus' => $body['syllabus'] ?? null,
            'status' => strtoupper(trim((string)($body['status'] ?? 'ACTIVE'))),
            'updatedAt' => $now,
        ];
        if (!empty($body['id'])) {
            Database::updateById('CoachingCourse', (string)$body['id'], $data);
            $id = (string)$body['id'];
        } else {
            $data['id'] = Database::cuid();
            $data['businessId'] = $bizId;
            $data['isActive'] = true;
            $data['createdAt'] = $now;
            $id = Database::insert('CoachingCourse', $data);
        }
        Helpers::jsonResponse(['success' => true, 'course' => Database::fetch("SELECT * FROM `CoachingCourse` WHERE id = ?", [$id])], 201);
    }

    public static function listFaculty(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `CoachingFaculty` WHERE businessId = ? AND isActive = 1 ORDER BY createdAt DESC", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'faculty' => $rows]);
    }

    public static function saveFaculty(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') Helpers::errorResponse('Faculty name is required.', 400);
        $now = Database::now();
        $data = [
            'name' => $name,
            'phone' => $body['phone'] ?? null,
            'email' => $body['email'] ?? null,
            'qualification' => $body['qualification'] ?? null,
            'experienceYears' => (float)($body['experienceYears'] ?? 0),
            'salaryAmount' => round((float)($body['salaryAmount'] ?? 0), 2),
            'subjects' => $body['subjects'] ?? null,
            'status' => strtoupper(trim((string)($body['status'] ?? 'ACTIVE'))),
            'updatedAt' => $now,
        ];
        if (!empty($body['id'])) {
            Database::updateById('CoachingFaculty', (string)$body['id'], $data);
            $id = (string)$body['id'];
        } else {
            $data['id'] = Database::cuid();
            $data['businessId'] = $bizId;
            $data['isActive'] = true;
            $data['createdAt'] = $now;
            $id = Database::insert('CoachingFaculty', $data);
        }
        Helpers::jsonResponse(['success' => true, 'faculty' => Database::fetch("SELECT * FROM `CoachingFaculty` WHERE id = ?", [$id])], 201);
    }

    public static function listBatches(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT b.*, c.name AS courseName, f.name AS facultyName
             FROM `CoachingBatch` b
             LEFT JOIN `CoachingCourse` c ON c.id = b.courseId
             LEFT JOIN `CoachingFaculty` f ON f.id = b.facultyId
             WHERE b.businessId = ? AND b.isActive = 1 ORDER BY b.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'batches' => $rows]);
    }

    public static function saveBatch(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') Helpers::errorResponse('Batch name is required.', 400);
        $now = Database::now();
        $data = [
            'courseId' => !empty($body['courseId']) ? $body['courseId'] : null,
            'facultyId' => !empty($body['facultyId']) ? $body['facultyId'] : null,
            'name' => $name,
            'timings' => $body['timings'] ?? null,
            'classDays' => $body['classDays'] ?? null,
            'capacity' => max(1, (int)($body['capacity'] ?? 40)),
            'startDate' => !empty($body['startDate']) ? substr((string)$body['startDate'], 0, 10) . ' 00:00:00.000' : null,
            'status' => strtoupper(trim((string)($body['status'] ?? 'ACTIVE'))),
            'updatedAt' => $now,
        ];
        if (!empty($body['id'])) {
            Database::updateById('CoachingBatch', (string)$body['id'], $data);
            $id = (string)$body['id'];
        } else {
            $data['id'] = Database::cuid();
            $data['businessId'] = $bizId;
            $data['isActive'] = true;
            $data['createdAt'] = $now;
            $id = Database::insert('CoachingBatch', $data);
        }
        Helpers::jsonResponse(['success' => true, 'batch' => Database::fetch("SELECT * FROM `CoachingBatch` WHERE id = ?", [$id])], 201);
    }

    public static function listStudents(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT s.*, c.name AS courseName, b.name AS batchName
             FROM `CoachingStudent` s
             LEFT JOIN `CoachingCourse` c ON c.id = s.courseId
             LEFT JOIN `CoachingBatch` b ON b.id = s.batchId
             WHERE s.businessId = ? AND s.isActive = 1 ORDER BY s.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'students' => $rows]);
    }

    public static function saveStudent(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') Helpers::errorResponse('Student name is required.', 400);
        $now = Database::now();
        $data = [
            'name' => $name,
            'phone' => $body['phone'] ?? null,
            'guardianName' => $body['guardianName'] ?? null,
            'guardianPhone' => $body['guardianPhone'] ?? null,
            'address' => $body['address'] ?? null,
            'dob' => !empty($body['dob']) ? substr((string)$body['dob'], 0, 10) . ' 00:00:00.000' : null,
            'admissionDate' => !empty($body['admissionDate']) ? substr((string)$body['admissionDate'], 0, 10) . ' 00:00:00.000' : $now,
            'courseId' => !empty($body['courseId']) ? $body['courseId'] : null,
            'batchId' => !empty($body['batchId']) ? $body['batchId'] : null,
            'status' => strtoupper(trim((string)($body['status'] ?? 'ACTIVE'))),
            'updatedAt' => $now,
        ];
        if (!empty($body['id'])) {
            Database::updateById('CoachingStudent', (string)$body['id'], $data);
            $id = (string)$body['id'];
        } else {
            $count = (int)Database::fetchColumn("SELECT COUNT(*) FROM `CoachingStudent` WHERE businessId = ?", [$bizId]);
            $data['id'] = Database::cuid();
            $data['businessId'] = $bizId;
            $data['studentCode'] = sprintf('STU-%s-%04d', gmdate('Y'), $count + 1);
            $data['isActive'] = true;
            $data['createdAt'] = $now;
            $id = Database::insert('CoachingStudent', $data);
        }
        Helpers::jsonResponse(['success' => true, 'student' => Database::fetch("SELECT * FROM `CoachingStudent` WHERE id = ?", [$id])], 201);
    }

    public static function listAttendance(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $date = trim((string)($_GET['date'] ?? gmdate('Y-m-d')));
        $rows = Database::fetchAll(
            "SELECT a.*, s.name AS studentName, s.studentCode, b.name AS batchName
             FROM `CoachingAttendance` a
             LEFT JOIN `CoachingStudent` s ON s.id = a.studentId
             LEFT JOIN `CoachingBatch` b ON b.id = a.batchId
             WHERE a.businessId = ? AND a.attendanceDate = ? ORDER BY s.name ASC",
            [$bizId, $date]
        );
        Helpers::jsonResponse(['success' => true, 'attendance' => $rows, 'date' => $date]);
    }

    public static function markAttendance(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $studentId = trim((string)($body['studentId'] ?? ''));
        $date = substr((string)($body['attendanceDate'] ?? gmdate('Y-m-d')), 0, 10);
        $status = strtoupper(trim((string)($body['status'] ?? 'PRESENT')));
        if ($studentId === '') Helpers::errorResponse('studentId is required.', 400);
        $now = Database::now();
        $existing = Database::fetch(
            "SELECT id FROM `CoachingAttendance` WHERE businessId = ? AND studentId = ? AND attendanceDate = ? LIMIT 1",
            [$bizId, $studentId, $date]
        );
        if ($existing) {
            Database::updateById('CoachingAttendance', $existing['id'], ['status' => $status, 'remarks' => $body['remarks'] ?? null, 'updatedAt' => $now]);
            $id = $existing['id'];
        } else {
            $id = Database::insert('CoachingAttendance', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'batchId' => !empty($body['batchId']) ? $body['batchId'] : null,
                'studentId' => $studentId,
                'attendanceDate' => $date,
                'status' => $status,
                'remarks' => $body['remarks'] ?? null,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
        }
        Helpers::jsonResponse(['success' => true, 'id' => $id]);
    }

    public static function listFees(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT f.*, s.name AS studentName, s.studentCode, c.name AS courseName
             FROM `CoachingFeeRecord` f
             LEFT JOIN `CoachingStudent` s ON s.id = f.studentId
             LEFT JOIN `CoachingCourse` c ON c.id = f.courseId
             WHERE f.businessId = ? ORDER BY f.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'fees' => $rows]);
    }

    public static function saveFee(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $studentId = trim((string)($body['studentId'] ?? ''));
        if ($studentId === '') Helpers::errorResponse('Student is required.', 400);

        $totalFee = round((float)($body['totalFee'] ?? 0), 2);
        $discount = round((float)($body['discountAmount'] ?? 0), 2);
        $lateFee = round((float)($body['lateFee'] ?? 0), 2);
        $paid = round((float)($body['paidAmount'] ?? 0), 2);
        $netFee = max(0.0, $totalFee - $discount + $lateFee);
        $balance = round(max(0.0, $netFee - $paid), 2);
        $status = $balance <= 0 ? 'PAID' : ($paid > 0 ? 'PARTIAL' : 'PENDING');
        $now = Database::now();

        $count = (int)Database::fetchColumn("SELECT COUNT(*) FROM `CoachingFeeRecord` WHERE businessId = ?", [$bizId]);
        $id = Database::insert('CoachingFeeRecord', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'studentId' => $studentId,
            'courseId' => !empty($body['courseId']) ? $body['courseId'] : null,
            'batchId' => !empty($body['batchId']) ? $body['batchId'] : null,
            'feeType' => strtoupper(trim((string)($body['feeType'] ?? 'TUITION'))),
            'totalFee' => $totalFee,
            'discountAmount' => $discount,
            'lateFee' => $lateFee,
            'paidAmount' => $paid,
            'balanceDue' => $balance,
            'dueDate' => !empty($body['dueDate']) ? substr((string)$body['dueDate'], 0, 10) . ' 00:00:00.000' : null,
            'paymentMethod' => strtoupper(trim((string)($body['paymentMethod'] ?? 'CASH'))),
            'receiptNumber' => sprintf('FEE-%s-%04d', gmdate('Y'), $count + 1),
            'paidAt' => $paid > 0 ? $now : null,
            'status' => $status,
            'notes' => $body['notes'] ?? null,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'fee' => Database::fetch("SELECT * FROM `CoachingFeeRecord` WHERE id = ?", [$id])], 201);
    }

    public static function listExams(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT e.*, c.name AS courseName, b.name AS batchName
             FROM `CoachingExam` e
             LEFT JOIN `CoachingCourse` c ON c.id = e.courseId
             LEFT JOIN `CoachingBatch` b ON b.id = e.batchId
             WHERE e.businessId = ? ORDER BY e.examDate DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'exams' => $rows]);
    }

    public static function saveExam(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $title = trim((string)($body['title'] ?? ''));
        if ($title === '') Helpers::errorResponse('Exam title is required.', 400);
        $now = Database::now();
        $id = Database::insert('CoachingExam', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'courseId' => !empty($body['courseId']) ? $body['courseId'] : null,
            'batchId' => !empty($body['batchId']) ? $body['batchId'] : null,
            'title' => $title,
            'examDate' => !empty($body['examDate']) ? substr((string)$body['examDate'], 0, 10) . ' 00:00:00.000' : $now,
            'maxMarks' => (float)($body['maxMarks'] ?? 100),
            'passingMarks' => (float)($body['passingMarks'] ?? 35),
            'status' => strtoupper(trim((string)($body['status'] ?? 'SCHEDULED'))),
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'exam' => Database::fetch("SELECT * FROM `CoachingExam` WHERE id = ?", [$id])], 201);
    }

    public static function saveResult(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $examId = trim((string)($body['examId'] ?? ''));
        $studentId = trim((string)($body['studentId'] ?? ''));
        if ($examId === '' || $studentId === '') Helpers::errorResponse('examId and studentId are required.', 400);

        $exam = Database::fetch("SELECT maxMarks, passingMarks FROM `CoachingExam` WHERE id = ? AND businessId = ?", [$examId, $bizId]);
        if (!$exam) Helpers::errorResponse('Exam not found.', 404);

        $marks = (float)($body['marksObtained'] ?? 0);
        $max = max(1.0, (float)($exam['maxMarks'] ?? 100));
        $pct = round(($marks / $max) * 100, 2);
        $passed = $marks >= (float)($exam['passingMarks'] ?? 35);
        $grade = $pct >= 90 ? 'A+' : ($pct >= 75 ? 'A' : ($pct >= 60 ? 'B' : ($pct >= 45 ? 'C' : ($passed ? 'D' : 'F'))));
        $now = Database::now();

        $id = Database::insert('CoachingResult', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'examId' => $examId,
            'studentId' => $studentId,
            'marksObtained' => $marks,
            'totalMarks' => $max,
            'percentage' => $pct,
            'grade' => $grade,
            'passed' => $passed,
            'remarks' => $body['remarks'] ?? null,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'result' => Database::fetch("SELECT * FROM `CoachingResult` WHERE id = ?", [$id])], 201);
    }

    public static function listResults(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT r.*, s.name AS studentName, s.studentCode, e.title AS examTitle
             FROM `CoachingResult` r
             LEFT JOIN `CoachingStudent` s ON s.id = r.studentId
             LEFT JOIN `CoachingExam` e ON e.id = r.examId
             WHERE r.businessId = ? ORDER BY r.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'results' => $rows]);
    }

    public static function listMaterials(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT m.*, c.name AS courseName, b.name AS batchName
             FROM `CoachingStudyMaterial` m
             LEFT JOIN `CoachingCourse` c ON c.id = m.courseId
             LEFT JOIN `CoachingBatch` b ON b.id = m.batchId
             WHERE m.businessId = ? ORDER BY m.createdAt DESC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'materials' => $rows]);
    }

    public static function saveMaterial(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $title = trim((string)($body['title'] ?? ''));
        $fileUrl = trim((string)($body['fileUrl'] ?? ''));
        if ($title === '' || $fileUrl === '') Helpers::errorResponse('Title and file URL are required.', 400);
        $now = Database::now();
        $id = Database::insert('CoachingStudyMaterial', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'courseId' => !empty($body['courseId']) ? $body['courseId'] : null,
            'batchId' => !empty($body['batchId']) ? $body['batchId'] : null,
            'title' => $title,
            'description' => $body['description'] ?? null,
            'fileUrl' => $fileUrl,
            'materialType' => strtoupper(trim((string)($body['materialType'] ?? 'PDF'))),
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'material' => Database::fetch("SELECT * FROM `CoachingStudyMaterial` WHERE id = ?", [$id])], 201);
    }
}
