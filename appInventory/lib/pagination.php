<?php
/**
 * Pagination Helper Functions
 * Reusable pagination system for all tables in the system
 */

/**
 * Get pagination parameters from request
 * @return array ['page' => int, 'per_page' => int]
 */
function get_pagination_params(): array {
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 10; // Fixed at 10 items per page
    return ['page' => $page, 'per_page' => $perPage];
}

/**
 * Calculate pagination info
 * @param int $totalItems Total number of items
 * @param int $currentPage Current page number
 * @param int $perPage Items per page
 * @return array Pagination info
 */
function calculate_pagination(int $totalItems, int $currentPage, int $perPage): array {
    $totalPages = max(1, (int)ceil($totalItems / $perPage));
    $currentPage = max(1, min($currentPage, $totalPages));
    $offset = ($currentPage - 1) * $perPage;
    
    return [
        'current_page' => $currentPage,
        'total_pages' => $totalPages,
        'total_items' => $totalItems,
        'per_page' => $perPage,
        'offset' => $offset,
        'has_previous' => $currentPage > 1,
        'has_next' => $currentPage < $totalPages,
        'start_item' => $totalItems > 0 ? $offset + 1 : 0,
        'end_item' => min($offset + $perPage, $totalItems)
    ];
}

/**
 * Slice array data for current page
 * @param array $data Full data array
 * @param int $currentPage Current page number
 * @param int $perPage Items per page
 * @return array Sliced data for current page
 */
function paginate_array(array $data, int $currentPage, int $perPage): array {
    $offset = ($currentPage - 1) * $perPage;
    return array_slice($data, $offset, $perPage);
}

/**
 * Render pagination controls
 * @param array $paginationInfo Result from calculate_pagination()
 * @param string $baseUrl Base URL for pagination links (without query params)
 * @param array $preserveParams Query parameters to preserve (e.g., ['search' => 'term'])
 * @return string HTML for pagination controls
 */
function render_pagination(array $paginationInfo, string $baseUrl = '', array $preserveParams = []): string {
    $currentPage = $paginationInfo['current_page'];
    $totalPages = $paginationInfo['total_pages'];
    $hasPrevious = $paginationInfo['has_previous'];
    $hasNext = $paginationInfo['has_next'];
    
    // Build query string with preserved parameters
    $queryParams = $preserveParams;
    $queryString = '';
    if (!empty($queryParams)) {
        $queryString = '&' . http_build_query($queryParams);
    }
    
    // If no pages, return empty
    if ($totalPages <= 1) {
        return '';
    }
    
    // Calculate page range to display (show max 7 page numbers)
    $maxPagesToShow = 7;
    $startPage = max(1, $currentPage - floor($maxPagesToShow / 2));
    $endPage = min($totalPages, $startPage + $maxPagesToShow - 1);
    
    // Adjust start if we're near the end
    if ($endPage - $startPage < $maxPagesToShow - 1) {
        $startPage = max(1, $endPage - $maxPagesToShow + 1);
    }
    
    $html = '<nav aria-label="Page navigation">';
    $html .= '<ul class="pagination justify-content-center mb-0">';
    
    // First page button
    if ($hasPrevious) {
        $firstUrl = $baseUrl . '?page=1' . $queryString;
        $html .= '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($firstUrl) . '" aria-label="First"><span aria-hidden="true">&laquo;&laquo;</span></a></li>';
    } else {
        $html .= '<li class="page-item disabled"><span class="page-link"><span aria-hidden="true">&laquo;&laquo;</span></span></li>';
    }
    
    // Previous button
    if ($hasPrevious) {
        $prevUrl = $baseUrl . '?page=' . ($currentPage - 1) . $queryString;
        $html .= '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($prevUrl) . '" aria-label="Previous"><span aria-hidden="true">&laquo;</span></a></li>';
    } else {
        $html .= '<li class="page-item disabled"><span class="page-link"><span aria-hidden="true">&laquo;</span></span></li>';
    }
    
    // Page numbers
    for ($i = $startPage; $i <= $endPage; $i++) {
        if ($i == $currentPage) {
            $html .= '<li class="page-item active"><span class="page-link">' . $i . '</span></li>';
        } else {
            $pageUrl = $baseUrl . '?page=' . $i . $queryString;
            $html .= '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($pageUrl) . '">' . $i . '</a></li>';
        }
    }
    
    // Next button
    if ($hasNext) {
        $nextUrl = $baseUrl . '?page=' . ($currentPage + 1) . $queryString;
        $html .= '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($nextUrl) . '" aria-label="Next"><span aria-hidden="true">&raquo;</span></a></li>';
    } else {
        $html .= '<li class="page-item disabled"><span class="page-link"><span aria-hidden="true">&raquo;</span></span></li>';
    }
    
    // Last page button
    if ($hasNext) {
        $lastUrl = $baseUrl . '?page=' . $totalPages . $queryString;
        $html .= '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($lastUrl) . '" aria-label="Last"><span aria-hidden="true">&raquo;&raquo;</span></a></li>';
    } else {
        $html .= '<li class="page-item disabled"><span class="page-link"><span aria-hidden="true">&raquo;&raquo;</span></span></li>';
    }
    
    $html .= '</ul>';
    $html .= '</nav>';
    
    // Add info text
    $startItem = $paginationInfo['start_item'];
    $endItem = $paginationInfo['end_item'];
    $totalItems = $paginationInfo['total_items'];
    $html .= '<div class="text-center mt-2 text-muted small">';
    $html .= 'Showing ' . number_format($startItem) . ' to ' . number_format($endItem) . ' of ' . number_format($totalItems) . ' entries';
    $html .= '</div>';
    
    return $html;
}

/**
 * Get current page URL without pagination parameter
 * @return string Current page URL
 */
function get_current_page_url(): string {
    $url = $_SERVER['PHP_SELF'];
    return $url;
}

