<?php
/**
 * Item Code Helper
 * Provides category to prefix mapping and validation for item codes
 */

// Category to prefix mapping
function get_category_prefix_map(): array {
    return [
        'Stationery' => 'A',
        'Beverages & Juice' => 'B',
        'Cleaning Material' => 'C',
        'Dry Goods' => 'D',
        'Dairy Product' => 'F',
        'Frozen Meats' => 'FA',
        'Gas' => 'G',
        'General Supplies' => 'GA',
        'Maintenance' => 'M',
        'Others' => 'OT',
        'Kitchen Utensil' => 'U'
    ];
}

/**
 * Get prefix for a category
 */
function get_category_prefix(string $category): string {
    $map = get_category_prefix_map();
    return $map[$category] ?? '';
}

/**
 * Validate item code format
 * @param string $code The item code to validate
 * @param string $category The category name
 * @return array ['valid' => bool, 'message' => string]
 */
function validate_item_code(string $code, string $category): array {
    $prefixMap = get_category_prefix_map();
    $prefix = $prefixMap[$category] ?? '';
    
    if (!$prefix) {
        return ['valid' => false, 'message' => 'Kategori tidak memiliki prefix yang valid'];
    }
    
    // Check if code starts with prefix
    if (strpos($code, $prefix) !== 0) {
        return ['valid' => false, 'message' => 'Kode harus dimulai dengan prefix ' . $prefix];
    }
    
    // Get the number part after prefix
    $numberPart = substr($code, strlen($prefix));
    
    // Check if number part is empty
    if (empty($numberPart)) {
        return ['valid' => false, 'message' => 'Kode harus memiliki angka setelah prefix'];
    }
    
    // Check if number part contains only digits
    if (!preg_match('/^\d+$/', $numberPart)) {
        return ['valid' => false, 'message' => 'Setelah prefix, hanya angka yang diperbolehkan'];
    }
    
    return ['valid' => true, 'message' => ''];
}

/**
 * Generate item code from category and number
 * @param string $category The category name
 * @param string $number The number part (digits only)
 * @return string The full item code
 */
function generate_item_code(string $category, string $number): string {
    $prefix = get_category_prefix($category);
    // Remove any non-digit characters from number
    $number = preg_replace('/\D/', '', $number);
    return $prefix . $number;
}

/**
 * Get JavaScript mapping for category prefix
 * Returns JavaScript object as string
 */
function get_category_prefix_map_js(): string {
    $map = get_category_prefix_map();
    $js = "const categoryPrefixMap = {\n";
    foreach ($map as $cat => $prefix) {
        $js .= "    '" . addslashes($cat) . "': '" . addslashes($prefix) . "',\n";
    }
    $js .= "};\n";
    return $js;
}

