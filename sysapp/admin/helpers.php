<?php

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function moneyNaira($amount): string
{
    return '₦' . number_format((float) $amount);
}

function statusBadge(string $status): string
{
    $status = strtolower($status);
    $class = in_array($status, ['success', 'pending', 'failed'], true) ? $status : 'pending';
    return '<span class="badge ' . $class . '">' . h(ucfirst($status)) . '</span>';
}

function fetchMetrics(PDO $pdo, int $days = 30): array
{
    $stmt = $pdo->query(
        "SELECT
            COUNT(*) AS total_count,
            SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) AS success_count,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_count,
            COALESCE(SUM(CASE WHEN status = 'success' THEN amount ELSE 0 END), 0) AS revenue
         FROM transactions"
    );

    $all = $stmt->fetch() ?: [
        'total_count' => 0,
        'success_count' => 0,
        'pending_count' => 0,
        'failed_count' => 0,
        'revenue' => 0,
    ];

    $today = $pdo->query(
        "SELECT
            COALESCE(SUM(CASE WHEN status = 'success' THEN amount ELSE 0 END), 0) AS revenue,
            SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) AS success_count
         FROM transactions
         WHERE DATE(COALESCE(created_at, NOW())) = CURDATE()"
    )->fetch() ?: ['revenue' => 0, 'success_count' => 0];

    $total = (int) ($all['total_count'] ?? 0);
    $success = (int) ($all['success_count'] ?? 0);

    return [
        'revenue_all' => (float) ($all['revenue'] ?? 0),
        'success_all' => $success,
        'pending_all' => (int) ($all['pending_count'] ?? 0),
        'failed_all' => (int) ($all['failed_count'] ?? 0),
        'total_all' => $total,
        'conversion' => $total > 0 ? round(($success / $total) * 100, 1) : 0,
        'revenue_today' => (float) ($today['revenue'] ?? 0),
        'success_today' => (int) ($today['success_count'] ?? 0),
    ];
}

function fetchProjectStats(PDO $pdo): array
{
    return $pdo->query(
        "SELECT
            project_name,
            COUNT(*) AS total_count,
            SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) AS success_count,
            COALESCE(SUM(CASE WHEN status = 'success' THEN amount ELSE 0 END), 0) AS revenue
         FROM transactions
         GROUP BY project_name
         ORDER BY revenue DESC, total_count DESC
         LIMIT 50"
    )->fetchAll();
}
