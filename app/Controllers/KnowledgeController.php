<?php
declare(strict_types=1);

class KnowledgeController
{
    public static function categories(): void
    {
        $orderCol = Database::hasColumn('KhCategory', 'displayOrder') ? 'displayOrder' : 'sortOrder';
        $rows = Database::fetchAll("SELECT * FROM `KhCategory` WHERE isActive = 1 ORDER BY `{$orderCol}` ASC");
        Helpers::jsonResponse(['success' => true, 'categories' => $rows]);
    }

    public static function categoryBySlug(string $slug): void
    {
        $cat = Database::fetch("SELECT * FROM `KhCategory` WHERE slug = ? LIMIT 1", [$slug]);
        if (!$cat) Helpers::errorResponse('Category not found.', 404);
        $cat['questions'] = Database::fetchAll("SELECT * FROM `KhQuestion` WHERE categoryId = ? AND status = 'PUBLISHED'", [$cat['id']]);
        $cat['articles'] = Database::fetchAll("SELECT * FROM `KhArticle` WHERE categoryId = ? AND status = 'PUBLISHED'", [$cat['id']]);
        Helpers::jsonResponse(['success' => true, 'category' => $cat]);
    }

    public static function articles(): void
    {
        $limit = isset($_GET['limit']) ? min(max(1, (int)$_GET['limit']), 50) : 20;
        $rows = Database::fetchAll("SELECT * FROM `KhArticle` WHERE status = 'PUBLISHED' ORDER BY createdAt DESC LIMIT {$limit}");
        Helpers::jsonResponse(['success' => true, 'articles' => $rows, 'total' => count($rows)]);
    }

    public static function articleBySlug(string $slug): void
    {
        $art = Database::fetch("SELECT * FROM `KhArticle` WHERE slug = ? LIMIT 1", [$slug]);
        if (!$art) Helpers::errorResponse('Article not found.', 404);
        Helpers::jsonResponse(['success' => true, 'article' => $art]);
    }

    public static function questions(): void
    {
        $limit = isset($_GET['limit']) ? min(max(1, (int)$_GET['limit']), 50) : 20;
        $rows = Database::fetchAll("SELECT * FROM `KhQuestion` WHERE status = 'PUBLISHED' ORDER BY createdAt DESC LIMIT {$limit}");
        Helpers::jsonResponse(['success' => true, 'questions' => $rows, 'total' => count($rows)]);
    }

    public static function questionBySlug(string $slug): void
    {
        $q = Database::fetch("SELECT * FROM `KhQuestion` WHERE slug = ? LIMIT 1", [$slug]);
        if (!$q) Helpers::errorResponse('Question not found.', 404);
        Helpers::jsonResponse(['success' => true, 'question' => $q]);
    }

    public static function search(): void
    {
        $q = trim((string)($_GET['q'] ?? ''));
        $like = "%{$q}%";
        $questions = $q !== '' ? Database::fetchAll("SELECT * FROM `KhQuestion` WHERE status = 'PUBLISHED' AND (title LIKE ? OR shortAnswer LIKE ?) LIMIT 20", [$like, $like]) : [];
        $articles = $q !== '' ? Database::fetchAll("SELECT * FROM `KhArticle` WHERE status = 'PUBLISHED' AND (title LIKE ? OR summary LIKE ?) LIMIT 20", [$like, $like]) : [];
        $categories = $q !== '' ? Database::fetchAll("SELECT * FROM `KhCategory` WHERE isActive = 1 AND name LIKE ? LIMIT 10", [$like]) : [];
        Helpers::jsonResponse(['success' => true, 'questions' => $questions, 'articles' => $articles, 'categories' => $categories]);
    }

    public static function feedback(): void
    {
        Helpers::jsonResponse(['success' => true]);
    }

    public static function submitQuestion(): void
    {
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('KhSubmission', [
            'id' => Database::cuid(),
            'questionText' => trim((string)($body['question'] ?? $body['questionText'] ?? '')),
            'submitterName' => $body['name'] ?? null,
            'submitterEmail' => $body['email'] ?? null,
            'status' => 'PENDING',
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'id' => $id], 201);
    }

    public static function adminDashboard(): void
    {
        Auth::requireSuperAdmin();
        Helpers::jsonResponse([
            'success' => true,
            'categoriesCount' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `KhCategory`"),
            'articlesCount' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `KhArticle`"),
            'questionsCount' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `KhQuestion`"),
            'submissionsCount' => (int)Database::fetchColumn("SELECT COUNT(*) FROM `KhSubmission`"),
        ]);
    }

    public static function adminCategories(): void { Auth::requireSuperAdmin(); self::categories(); }
    public static function adminCreateCategory(): void
    {
        Auth::requireSuperAdmin();
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('KhCategory', [
            'id' => Database::cuid(),
            'name' => $body['name'] ?? 'Category',
            'slug' => $body['slug'] ?? strtolower(preg_replace('/[^a-z0-9]+/i', '-', (string)($body['name'] ?? 'cat'))),
            'description' => $body['description'] ?? null,
            'isActive' => 1,
            'sortOrder' => (int)($body['sortOrder'] ?? 0),
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'id' => $id], 201);
    }

    public static function adminArticles(): void
    {
        Auth::requireSuperAdmin();
        $rows = Database::fetchAll("SELECT * FROM `KhArticle` ORDER BY createdAt DESC");
        Helpers::jsonResponse(['success' => true, 'articles' => $rows]);
    }

    public static function adminCreateArticle(): void
    {
        Auth::requireSuperAdmin();
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('KhArticle', [
            'id' => Database::cuid(),
            'categoryId' => $body['categoryId'] ?? '',
            'title' => $body['title'] ?? 'Article',
            'slug' => $body['slug'] ?? ('art-' . time()),
            'summary' => $body['summary'] ?? '',
            'content' => $body['content'] ?? '',
            'status' => $body['status'] ?? 'PUBLISHED',
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'id' => $id], 201);
    }

    public static function adminQuestions(): void
    {
        Auth::requireSuperAdmin();
        $rows = Database::fetchAll("SELECT * FROM `KhQuestion` ORDER BY createdAt DESC");
        Helpers::jsonResponse(['success' => true, 'questions' => $rows]);
    }

    public static function adminCreateQuestion(): void
    {
        Auth::requireSuperAdmin();
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('KhQuestion', [
            'id' => Database::cuid(),
            'categoryId' => $body['categoryId'] ?? '',
            'title' => $body['title'] ?? 'Question',
            'slug' => $body['slug'] ?? ('q-' . time()),
            'shortAnswer' => $body['shortAnswer'] ?? '',
            'detailedAnswer' => $body['detailedAnswer'] ?? '',
            'status' => $body['status'] ?? 'PUBLISHED',
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'id' => $id], 201);
    }

    public static function adminSubmissions(): void
    {
        Auth::requireSuperAdmin();
        $rows = Database::fetchAll("SELECT * FROM `KhSubmission` ORDER BY createdAt DESC");
        Helpers::jsonResponse(['success' => true, 'submissions' => $rows]);
    }
}
