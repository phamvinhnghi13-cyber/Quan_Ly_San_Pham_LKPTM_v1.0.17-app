<?php
/**
 * WPCode PHP Snippet - Linh Kiện Pin Tháp Mười App Sync (v1.0.17)
 * Hướng dẫn: Vào WPCode -> + Add Snippet -> Add Your Custom Code (PHP Snippet)
 * Bỏ dòng <?php ở đầu khi dán vào WPCode, bật Active và bấm Save Snippet.
 */

// 1. Mở CORS cho App đồng bộ 2 chiều
add_action('rest_api_init', function() {
  remove_filter('rest_pre_serve_request', 'rest_send_cors_headers');
  add_filter('rest_pre_serve_request', function($v) {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, Content-Disposition');
    return $v;
  });
}, 15);

// Hàm phụ lưu ảnh base64 vào Thư viện WordPress Media
if (!function_exists('lkptm_save_base64_image')) {
  function lkptm_save_base64_image($base64_str, $post_id, $title = 'lkptm-sp') {
    if (!preg_match('/^data:image\/([a-zA-Z0-9+]+);base64,/', $base64_str, $type)) {
      return 0;
    }
    $data = base64_decode(substr($base64_str, strpos($base64_str, ',') + 1));
    if (!$data) return 0;
    $ext = strtolower($type[1]) === 'png' ? 'png' : 'jpg';
    $filename = 'lkptm-' . $post_id . '-' . wp_generate_password(6, false) . '.' . $ext;
    $upload = wp_upload_bits($filename, null, $data);
    if (!empty($upload['error'])) return 0;

    $wp_filetype = wp_check_filetype($filename, null);
    $attach_id = wp_insert_attachment([
      'post_mime_type' => $wp_filetype['type'] ?: 'image/jpeg',
      'post_title'     => sanitize_file_name($title),
      'post_content'   => '',
      'post_status'    => 'inherit'
    ], $upload['file'], $post_id);

    if (is_wp_error($attach_id)) return 0;
    require_once(ABSPATH . 'wp-admin/includes/image.php');
    wp_update_attachment_metadata($attach_id, wp_generate_attachment_metadata($attach_id, $upload['file']));
    return $attach_id;
  }
}

// 2. Tự động nhận & gắn Ảnh đại diện + Album ảnh sản phẩm đẩy từ App (không cần WP App Password)
add_action('woocommerce_rest_insert_product_object', function($product, $request) {
  $meta = $request->get_param('meta_data');
  if (!is_array($meta)) return;
  $changed = false;

  foreach ($meta as $m) {
    if (!isset($m['key'])) continue;

    // Ảnh đại diện
    if ($m['key'] === '_lkptm_image_base64' && !empty($m['value'])) {
      $attach_id = lkptm_save_base64_image($m['value'], $product->get_id(), $product->get_name());
      if ($attach_id) {
        $product->set_image_id($attach_id);
        $changed = true;
      }
      $product->delete_meta_data('_lkptm_image_base64');
      delete_post_meta($product->get_id(), '_lkptm_image_base64');
    }

    // Album hình ảnh sản phẩm
    if ($m['key'] === '_lkptm_gallery_base64' && !empty($m['value'])) {
      $list = is_array($m['value']) ? $m['value'] : json_decode($m['value'], true);
      if (is_array($list)) {
        $gallery_ids = $product->get_gallery_image_ids();
        if (!is_array($gallery_ids)) $gallery_ids = [];
        foreach ($list as $img_b64) {
          $aid = lkptm_save_base64_image($img_b64, $product->get_id(), $product->get_name() . '-album');
          if ($aid) $gallery_ids[] = $aid;
        }
        $product->set_gallery_image_ids(array_values(array_unique($gallery_ids)));
        $changed = true;
      }
      $product->delete_meta_data('_lkptm_gallery_base64');
      delete_post_meta($product->get_id(), '_lkptm_gallery_base64');
    }
  }

  if ($changed) {
    $product->save();
  }
}, 10, 2);
