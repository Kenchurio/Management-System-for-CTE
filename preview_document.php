<?php
require_once 'session_config.php';
require_once 'database.php';

// Check if user is logged in
if(!isset($_SESSION["user_id"])){
    header("Location: index.php");
    exit();
}

$user_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
$user_stmt->bind_param("i", $_SESSION["user_id"]);
$user_stmt->execute();
$user_result = $user_stmt->get_result();
$user_data = $user_result->fetch_assoc();
$user_stmt->close();

if(!in_array($user_data['role'], ['admin', 'secretary'])) {
    header("Location: dashboard.php");
    exit();
}

// Get the file path
$file_path = isset($_GET['file']) ? $_GET['file'] : '';

if(empty($file_path)) {
    http_response_code(400);
    exit("No file specified");
}

// Security: Ensure the file path is within the uploads directory
$real_path = realpath($file_path);
$uploads_dir = realpath(__DIR__ . '/uploads');

if($real_path === false || strpos($real_path, $uploads_dir) !== 0) {
    http_response_code(403);
    exit("Invalid file path");
}

if(!file_exists($file_path)) {
    http_response_code(404);
    exit("File not found");
}

$file_ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));

// For DOCX files, extract and display content
if($file_ext === 'docx' || $file_ext === 'doc') {
    $filename = basename($file_path);
    
    // Function to extract text from DOCX (without external libraries)
    function extractDocxText($filepath) {
        $zip = new ZipArchive;
        $content = '';
        
        if ($zip->open($filepath) === TRUE) {
            // Read document.xml which contains the text content
            $xml_content = $zip->getFromName("word/document.xml");
            
            if ($xml_content !== false) {
                $xml = simplexml_load_string($xml_content);
                $xml->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                
                // Extract paragraphs
                $paragraphs = $xml->xpath('//w:p');
                $para_count = 0;
                
                foreach ($paragraphs as $paragraph) {
                    $texts = $paragraph->xpath('.//w:t');
                    $para_text = '';
                    foreach ($texts as $text) {
                        $para_text .= (string)$text;
                    }
                    
                    if (trim($para_text) !== '') {
                        // Check if it looks like a heading (short text, often in caps or title case)
                        $trimmed = trim($para_text);
                        $is_heading = false;
                        
                        // Heading heuristics: short length, ends without punctuation, or all caps
                        if (strlen($trimmed) < 80 && 
                            !preg_match('/[.!?]$/', $trimmed) && 
                            ($para_count == 0 || $trimmed === strtoupper($trimmed) || preg_match('/^[A-Z][A-Za-z\s]+$/', $trimmed))) {
                            $is_heading = true;
                        }
                        
                        if ($is_heading && strlen($trimmed) < 100) {
                            $content .= '<h3>' . htmlspecialchars($para_text) . '</h3>';
                        } else {
                            $content .= '<p>' . htmlspecialchars($para_text) . '</p>';
                        }
                        $para_count++;
                    } else {
                        // Empty paragraph - add spacing
                        if ($para_count > 0) {
                            $content .= '<div class="spacer"></div>';
                        }
                    }
                }
                
                // If no content found, try alternative extraction
                if (empty($content)) {
                    $content = '<p><em>Content extraction failed. The document structure may not be standard.</em></p>';
                }
            }
            $zip->close();
        } else {
            $content = '<p><em>Unable to open document file.</em></p>';
        }
        
        return $content;
    }
    
    $document_content = extractDocxText($file_path);
    $filesize = filesize($file_path);
    $filesize_mb = round($filesize / 1048576, 2);
    
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Document Preview - <?php echo htmlspecialchars($filename); ?></title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }
            body {
                background: #f5f7fa;
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                padding: 0;
            }
            .preview-header {
                background: white;
                padding: 16px 24px;
                border-bottom: 2px solid #e5e7eb;
                display: flex;
                justify-content: space-between;
                align-items: center;
                position: sticky;
                top: 0;
                z-index: 100;
                box-shadow: 0 2px 4px rgba(0,0,0,0.05);
                gap: 16px;
            }
            .header-left {
                display: flex;
                align-items: center;
                gap: 12px;
                flex: 1;
                min-width: 0; /* Critical for text-overflow to work */
                overflow: hidden;
            }
            .doc-icon {
                width: 40px;
                height: 40px;
                background: linear-gradient(135deg, #2b579a 0%, #1e3a6b 100%);
                border-radius: 8px;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            .doc-icon i {
                color: white;
                font-size: 20px;
            }
            .header-info {
                flex: 1;
                min-width: 0; /* Critical for text-overflow to work */
                overflow: hidden;
            }
            .header-info h2 {
                font-size: 16px;
                font-weight: 600;
                color: #1f2937;
                margin-bottom: 2px;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }
            .header-info .meta {
                font-size: 13px;
                color: #6b7280;
            }
            .header-actions {
                display: flex;
                gap: 8px;
                flex-shrink: 0;
            }
            .btn {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                padding: 10px 16px;
                border-radius: 8px;
                text-decoration: none;
                font-weight: 600;
                font-size: 14px;
                transition: all 0.2s;
                border: none;
                cursor: pointer;
            }
            .btn-primary {
                background: #5b8def;
                color: white;
            }
            .btn-primary:hover {
                background: #4a7de0;
                transform: translateY(-1px);
            }
            .btn-secondary {
                background: white;
                color: #5b8def;
                border: 1px solid #5b8def;
            }
            .btn-secondary:hover {
                background: #f0f5ff;
            }
            .document-container {
                max-width: 900px;
                margin: 32px auto;
                padding: 0 24px 48px;
            }
            .document-paper {
                background: white;
                padding: 72px 88px;
                border-radius: 8px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.08);
                min-height: 800px;
                line-height: 1.9;
                font-size: 16px;
            }
            .document-paper h3 {
                color: #1f2937;
                font-size: 20px;
                font-weight: 700;
                margin-top: 32px;
                margin-bottom: 16px;
                padding-bottom: 8px;
                border-bottom: 2px solid #e5e7eb;
                line-height: 1.4;
            }
            .document-paper h3:first-child {
                margin-top: 0;
            }
            .document-paper p {
                margin-bottom: 20px;
                color: #374151;
                font-size: 16px;
                text-align: left;
                line-height: 1.9;
            }
            .document-paper p:last-child {
                margin-bottom: 0;
            }
            .document-paper .spacer {
                height: 16px;
            }
            .document-paper em {
                color: #6b7280;
                font-style: italic;
            }
            /* Make lists more readable if present */
            .document-paper ul, .document-paper ol {
                margin: 16px 0 20px 24px;
                color: #374151;
            }
            .document-paper li {
                margin-bottom: 8px;
                line-height: 1.8;
            }
            .alert {
                background: #eff6ff;
                border-left: 4px solid #3b82f6;
                padding: 16px 20px;
                margin-bottom: 24px;
                border-radius: 8px;
                font-size: 14px;
                color: #1e40af;
                line-height: 1.6;
            }
            .alert i {
                margin-right: 8px;
                color: #3b82f6;
            }
            .loading {
                text-align: center;
                padding: 100px 20px;
                color: #6b7280;
            }
            .spinner {
                width: 50px;
                height: 50px;
                border: 4px solid #e5e7eb;
                border-top-color: #5b8def;
                border-radius: 50%;
                animation: spin 1s linear infinite;
                margin: 0 auto 16px;
            }
            @keyframes spin {
                to { transform: rotate(360deg); }
            }
            @media (max-width: 768px) {
                .document-paper {
                    padding: 40px 28px;
                    font-size: 15px;
                }
                .document-paper h3 {
                    font-size: 18px;
                    margin-top: 24px;
                }
                .document-paper p {
                    font-size: 15px;
                    margin-bottom: 16px;
                }
                .header-info h2 {
                    font-size: 14px;
                }
                .btn {
                    padding: 8px 12px;
                    font-size: 13px;
                }
                .btn span {
                    display: none;
                }
            }
        </style>
    </head>
    <body>
        <div class="preview-header">
            <div class="header-left">
                <div class="doc-icon">
                    <i class="fas fa-file-word"></i>
                </div>
                <div class="header-info">
                    <h2 title="<?php echo htmlspecialchars($filename); ?>"><?php echo htmlspecialchars($filename); ?></h2>
                    <div class="meta"><?php echo $filesize_mb; ?> MB • DOCX Document</div>
                </div>
            </div>
            <div class="header-actions">
                <a href="<?php echo htmlspecialchars($file_path); ?>" download class="btn btn-primary">
                    <i class="fas fa-download"></i>
                    <span>Download</span>
                </a>
            </div>
        </div>
        
        <div class="document-container">
            <div class="alert">
                <i class="fas fa-info-circle"></i>
                <strong>Text Preview:</strong> This is a simplified text extraction from the Word document. Formatting, images, tables, and special elements are not displayed. Download the file to see the complete document with all formatting.
            </div>
            
            <div class="document-paper">
                <?php echo $document_content; ?>
            </div>
        </div>
    </body>
    </html>
    <?php
} else {
    // For other file types, just display directly
    $mime_types = [
        'pdf' => 'application/pdf',
        'txt' => 'text/plain',
        'csv' => 'text/csv',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif'
    ];
    
    $mime_type = isset($mime_types[$file_ext]) ? $mime_types[$file_ext] : 'application/octet-stream';
    
    header('Content-Type: ' . $mime_type);
    if (isset($_GET['download']) && $_GET['download'] == '1') {
        header('Content-Disposition: attachment; filename="' . basename($file_path) . '"');
    } else {
        header('Content-Disposition: inline; filename="' . basename($file_path) . '"');
    }
    readfile($file_path);
}

mysqli_close($conn);
?>