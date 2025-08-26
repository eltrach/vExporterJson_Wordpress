<?php
/**
 * Plugin Name: Export Posts as Pretty JSON (with Meta/ACF)
 * Description: Secure REST export of any post type with meta and ACF fields as pretty JSON. Includes a styled admin UI with progress and download.
 * Version: 1.0.0
 * Author: vdev
 * Requires at least: 5.6
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('EPJ_VERSION', '1.0.0');
define('EPJ_PLUGIN_FILE', __FILE__);
define('EPJ_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('EPJ_PLUGIN_URL', plugin_dir_url(__FILE__));

class EPJ_Plugin {
    const NS = 'epj/v1';
    const TRANSIENT_PREFIX = 'epj_export_';

    public function __construct() {
        add_action('rest_api_init', [$this, 'register_rest_routes']);
        add_action('admin_menu', [$this, 'register_admin_page']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
    }

    public function register_admin_page() {
        add_management_page(
            __('Export Posts as JSON', 'epj'),
            __('Export Posts as JSON', 'epj'),
            'export',
            'epj-export',
            [$this, 'render_admin_page']
        );
    }

    public function enqueue_admin_assets($hook) {
        if ($hook !== 'tools_page_epj-export') {
            return;
        }
        wp_enqueue_style('epj-admin', EPJ_PLUGIN_URL . 'assets/css/admin.css', [], EPJ_VERSION);
        wp_enqueue_script('epj-admin', EPJ_PLUGIN_URL . 'assets/js/admin.js', ['wp-i18n', 'wp-element'], EPJ_VERSION, true);
        wp_localize_script('epj-admin', 'epjAdmin', [
            'restUrl' => esc_url_raw(rest_url(self::NS . '/')), 
            'nonce'   => wp_create_nonce('wp_rest'),
            'strings' => [
                'title' => __('Export Posts as JSON', 'epj'),
                'start' => __('Start Export', 'epj'),
                'cancel' => __('Cancel', 'epj'),
                'downloading' => __('Download JSON', 'epj'),
            ],
        ]);
    }

    public function render_admin_page() {
        $post_types = get_post_types(['public' => true], 'objects');
        $can_acf = function_exists('get_fields');
        ?>
        <div class="epj-wrap">
            <h1><?php echo esc_html__('Export Posts as Pretty JSON', 'epj'); ?></h1>
            <div class="epj-card">
                <form id="epj-form">
                    <div class="epj-row">
                        <label><?php esc_html_e('Export Type', 'epj'); ?></label>
                        <div class="epj-checkboxes">
                            <label><input type="radio" name="export_type" value="posts" checked> <?php esc_html_e('Posts', 'epj'); ?></label>
                            <label><input type="radio" name="export_type" value="users"> <?php esc_html_e('Users', 'epj'); ?></label>
                        </div>
                    </div>
                    <div class="epj-row epj-post-only">
                        <label for="epj-post-types"><?php esc_html_e('Post Types', 'epj'); ?></label>
                        <select id="epj-post-types" name="post_types[]" multiple required>
                            <?php foreach ($post_types as $type => $obj): ?>
                                <option value="<?php echo esc_attr($type); ?>"><?php echo esc_html($obj->labels->singular_name . ' (' . $type . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small><?php esc_html_e('Hold Cmd/Ctrl to select multiple types.', 'epj'); ?></small>
                    </div>
                    <div class="epj-row epj-post-only">
                        <label><?php esc_html_e('Statuses', 'epj'); ?></label>
                        <div class="epj-checkboxes">
                            <?php foreach (['publish','draft','pending','private','future'] as $status): ?>
                                <label><input type="checkbox" name="post_status[]" value="<?php echo esc_attr($status); ?>" <?php checked($status, 'publish'); ?>> <?php echo esc_html(ucfirst($status)); ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="epj-row epj-grid">
                        <label><input type="checkbox" name="include_meta" value="1" checked> <?php esc_html_e('Include Custom Fields (meta)', 'epj'); ?></label>
                        <label><input type="checkbox" name="include_acf" value="1" <?php checked($can_acf); ?> <?php disabled(!$can_acf); ?>> <?php esc_html_e('Include ACF fields', 'epj'); ?> <?php if (!$can_acf) echo '<small>(' . esc_html__('ACF not detected', 'epj') . ')</small>'; ?></label>
                        <label class="epj-post-only"><input type="checkbox" name="include_content" value="1" checked> <?php esc_html_e('Include Content', 'epj'); ?></label>
                        <label class="epj-post-only"><input type="checkbox" name="include_excerpt" value="1"> <?php esc_html_e('Include Excerpt', 'epj'); ?></label>
                        <label class="epj-post-only"><input type="checkbox" name="include_featured" value="1" checked> <?php esc_html_e('Include Featured Image', 'epj'); ?></label>
                    </div>
                    <div class="epj-row">
                        <label for="epj-batch"><?php esc_html_e('Batch size', 'epj'); ?></label>
                        <input id="epj-batch" type="number" name="per_page" min="10" max="500" value="100">
                    </div>
                    <div class="epj-actions">
                        <button type="submit" class="button button-primary epj-btn-start"><?php esc_html_e('Start Export', 'epj'); ?></button>
                        <button type="button" class="button epj-btn-cancel" disabled><?php esc_html_e('Cancel', 'epj'); ?></button>
                    </div>
                </form>

                <div id="epj-progress" class="epj-progress hidden">
                    <div class="epj-progress-bar"><span class="epj-progress-fill" style="width:0%"></span></div>
                    <div class="epj-progress-info">
                        <span class="epj-status-text"><?php esc_html_e('Waiting to start…', 'epj'); ?></span>
                        <span class="epj-counts"></span>
                    </div>
                    <div class="epj-result hidden">
                        <a class="button button-primary epj-download" href="#" download><?php esc_html_e('Download JSON', 'epj'); ?></a>
                        <a class="button epj-view-link" target="_blank" href="#"><?php esc_html_e('Open in new tab', 'epj'); ?></a>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public function register_rest_routes() {
        register_rest_route(self::NS, '/export/start', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_start_export'],
            'permission_callback' => [$this, 'permission_export'],
            'args' => [
                'export_type' => ['type' => 'string', 'required' => false],
                'post_types' => ['type' => 'array', 'required' => false],
                'post_status' => ['type' => 'array', 'required' => false],
                'include_meta' => ['type' => 'boolean', 'required' => false],
                'include_acf' => ['type' => 'boolean', 'required' => false],
                'include_content' => ['type' => 'boolean', 'required' => false],
                'include_excerpt' => ['type' => 'boolean', 'required' => false],
                'include_featured' => ['type' => 'boolean', 'required' => false],
                'per_page' => ['type' => 'integer', 'required' => false],
            ]
        ]);

        register_rest_route(self::NS, '/export/process', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_process_export'],
            'permission_callback' => [$this, 'permission_export'],
            'args' => [ 
                'job_id' => ['type' => 'string', 'required' => true],
                'max_runtime' => ['type' => 'number', 'required' => false],
            ]
        ]);

        register_rest_route(self::NS, '/export/status', [
            'methods' => 'GET',
            'callback' => [$this, 'rest_status_export'],
            'permission_callback' => [$this, 'permission_export'],
            'args' => [ 'job_id' => ['type' => 'string', 'required' => true] ]
        ]);

        register_rest_route(self::NS, '/export/cancel', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_cancel_export'],
            'permission_callback' => [$this, 'permission_export'],
            'args' => [ 'job_id' => ['type' => 'string', 'required' => true] ]
        ]);
    }

    public function permission_export() {
        return current_user_can('export');
    }

    private function sanitize_post_types($types) {
        $list = [];
        $registered = get_post_types([], 'names');
        foreach ((array)$types as $t) {
            $t = sanitize_key($t);
            if (in_array($t, $registered, true)) {
                $list[] = $t;
            }
        }
        return array_values(array_unique($list));
    }

    private function sanitize_statuses($statuses) {
        $allowed = ['publish','draft','pending','private','future'];
        $result = [];
        foreach ((array)$statuses as $s) {
            $s = sanitize_key($s);
            if (in_array($s, $allowed, true)) {
                $result[] = $s;
            }
        }
        if (!$result) {
            $result = ['publish'];
        }
        return $result;
    }

    private function get_uploads_dir() {
        $uploads = wp_upload_dir();
        $dir = trailingslashit($uploads['basedir']) . 'epj-exports';
        if (!file_exists($dir)) {
            wp_mkdir_p($dir);
        }
        return [
            'dir' => $dir,
            'url' => trailingslashit($uploads['baseurl']) . 'epj-exports',
        ];
    }

    private function put_json_opening($file) {
        if (!file_exists($file)) {
            file_put_contents($file, "[\n");
        } else {
            // Ensure file starts new
            file_put_contents($file, "[\n");
        }
    }

    private function put_json_closing($file) {
        $fh = fopen($file, 'a');
        if ($fh) {
            fwrite($fh, "\n]\n");
            fclose($fh);
        }
    }

    private function transient_key($job_id) {
        return self::TRANSIENT_PREFIX . $job_id;
    }

    private function create_job_id() {
        if (function_exists('wp_generate_uuid4')) {
            return 'epj_' . wp_generate_uuid4();
        }
        return 'epj_' . wp_unique_id();
    }

    public function rest_start_export(\WP_REST_Request $req) {
        $export_type = sanitize_key($req->get_param('export_type') ?: 'posts');
        if (!in_array($export_type, ['posts','users'], true)) {
            $export_type = 'posts';
        }

        $include_meta = (bool)$req->get_param('include_meta');
        $include_acf = (bool)$req->get_param('include_acf');
        $per_page = (int)$req->get_param('per_page');
        if ($per_page < 10 || $per_page > 500) {
            $per_page = 100;
        }

        // Posts-specific params
        $post_types = [];
        $statuses = [];
        $include_content = false;
        $include_excerpt = false;
        $include_featured = false;
        if ($export_type === 'posts') {
            $post_types = $this->sanitize_post_types($req->get_param('post_types'));
            if (empty($post_types)) {
                return new \WP_Error('epj_invalid_types', __('No valid post types provided.', 'epj'), ['status' => 400]);
            }
            $statuses = $this->sanitize_statuses($req->get_param('post_status'));
            $include_content = (bool)$req->get_param('include_content');
            $include_excerpt = (bool)$req->get_param('include_excerpt');
            $include_featured = (bool)$req->get_param('include_featured');
        }

        $uploads = $this->get_uploads_dir();
        if (!is_dir($uploads['dir']) || !is_writable($uploads['dir'])) {
            return new \WP_Error('epj_uploads', __('Export directory not writable.', 'epj'), ['status' => 500]);
        }

        $job_id = $this->create_job_id();
        $file_path = trailingslashit($uploads['dir']) . $job_id . '.json';

        // Pre-calc total
        if ($export_type === 'posts') {
            $q = new \WP_Query([
                'post_type' => $post_types,
                'post_status' => $statuses,
                'posts_per_page' => 1,
                'paged' => 1,
                'fields' => 'ids',
                'orderby' => 'ID',
                'order' => 'ASC',
                'no_found_rows' => false,
            ]);
            $total = (int) $q->found_posts;
        } else {
            $uq = new \WP_User_Query([
                'number' => 1,
                'fields' => 'ID',
                'count_total' => true,
            ]);
            $total = (int) $uq->get_total();
        }

        $this->put_json_opening($file_path);

        $job = [
            'id' => $job_id,
            'file_path' => $file_path,
            'file_url' => trailingslashit($uploads['url']) . $job_id . '.json',
            'export_type' => $export_type,
            'post_types' => $post_types,
            'post_status' => $statuses,
            'include_meta' => $include_meta,
            'include_acf' => $include_acf && function_exists('get_fields'),
            'include_content' => $include_content,
            'include_excerpt' => $include_excerpt,
            'include_featured' => $include_featured,
            'per_page' => $per_page,
            'page' => 1,
            'processed' => 0,
            'total' => $total,
            'has_written' => false,
            'status' => 'running',
            'created_at' => time(),
            'closed' => false,
        ];

        set_transient($this->transient_key($job_id), $job, HOUR_IN_SECONDS);

        return rest_ensure_response([
            'job_id' => $job_id,
            'status' => 'running',
            'processed' => 0,
            'total' => $total,
            'per_page' => $per_page,
            'file_url' => null,
        ]);
    }

    public function rest_process_export(\WP_REST_Request $req) {
        $job_id = sanitize_text_field($req->get_param('job_id'));
        $key = $this->transient_key($job_id);
        $job = get_transient($key);
        if (!$job) {
            return new \WP_Error('epj_not_found', __('Export job not found or expired.', 'epj'), ['status' => 404]);
        }
        if ($job['status'] === 'done') {
            return rest_ensure_response($this->job_public_payload($job));
        }

        // Allow processing multiple pages in one request to avoid rate limits
        $start_time = microtime(true);
        $budget = (float) $req->get_param('max_runtime');
        if ($budget <= 0) { $budget = 5.0; }
        if ($budget > 20) { $budget = 20.0; }

        $fh = fopen($job['file_path'], 'a');
        if (!$fh) {
            return new \WP_Error('epj_file', __('Unable to write export file.', 'epj'), ['status' => 500]);
        }

        while (true) {
            // Stop if out of time budget
            $elapsed = microtime(true) - $start_time;
            if ($elapsed >= $budget) {
                break;
            }

            if (($job['export_type'] ?? 'posts') === 'users') {
                $offset = max(0, (int) (($job['page'] - 1) * $job['per_page']));
                $uq = new \WP_User_Query([
                    'number' => $job['per_page'],
                    'offset' => $offset,
                    'fields' => 'ID',
                    'orderby' => 'ID',
                    'order' => 'ASC',
                ]);
                $ids = (array) $uq->get_results();
            } else {
                $args = [
                    'post_type' => $job['post_types'],
                    'post_status' => $job['post_status'],
                    'posts_per_page' => $job['per_page'],
                    'paged' => $job['page'],
                    'fields' => 'ids',
                    'orderby' => 'ID',
                    'order' => 'ASC',
                    'no_found_rows' => true,
                ];
                $query = new \WP_Query($args);
                $ids = (array) $query->posts;
            }

            if (empty($ids)) {
                // No more posts to process; close and finish
                if (!$job['closed']) {
                    $this->put_json_closing($job['file_path']);
                    $job['closed'] = true;
                }
                $job['status'] = 'done';
                break;
            }

            foreach ($ids as $entity_id) {
                if (($job['export_type'] ?? 'posts') === 'users') {
                    $payload = $this->build_user_payload($entity_id, $job);
                } else {
                    $payload = $this->build_post_payload($entity_id, $job);
                }
                $json = wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($json === false) {
                    $json = '{}';
                }
                if ($job['has_written']) {
                    fwrite($fh, ",\n");
                } else {
                    $job['has_written'] = true;
                }
                fwrite($fh, $json);
                $job['processed']++;
            }

            $job['page']++;

            if ($job['total'] > 0 && $job['processed'] >= $job['total']) {
                if (!$job['closed']) {
                    $this->put_json_closing($job['file_path']);
                    $job['closed'] = true;
                }
                $job['status'] = 'done';
                break;
            }
        }

        fclose($fh);
        set_transient($key, $job, HOUR_IN_SECONDS);
        return rest_ensure_response($this->job_public_payload($job));
    }

    public function rest_status_export(\WP_REST_Request $req) {
        $job_id = sanitize_text_field($req->get_param('job_id'));
        $job = get_transient($this->transient_key($job_id));
        if (!$job) {
            return new \WP_Error('epj_not_found', __('Export job not found or expired.', 'epj'), ['status' => 404]);
        }
        return rest_ensure_response($this->job_public_payload($job));
    }

    public function rest_cancel_export(\WP_REST_Request $req) {
        $job_id = sanitize_text_field($req->get_param('job_id'));
        $key = $this->transient_key($job_id);
        $job = get_transient($key);
        if ($job && isset($job['file_path']) && file_exists($job['file_path'])) {
            @unlink($job['file_path']);
        }
        delete_transient($key);
        return rest_ensure_response(['status' => 'cancelled']);
    }

    private function job_public_payload(array $job) {
        $pct = ($job['total'] > 0) ? min(100, (int) floor(($job['processed'] / $job['total']) * 100)) : 0;
        return [
            'job_id' => $job['id'],
            'status' => $job['status'],
            'processed' => (int)$job['processed'],
            'total' => (int)$job['total'],
            'percent' => $pct,
            'file_url' => ($job['status'] === 'done') ? $job['file_url'] : null,
        ];
    }

    private function build_post_payload($post_id, array $job) {
        $post = get_post($post_id);
        if (!$post) {
            return [];
        }

        $data = [
            'id' => $post->ID,
            'type' => $post->post_type,
            'status' => $post->post_status,
            'slug' => $post->post_name,
            'title' => get_the_title($post),
            'date' => get_post_time('c', true, $post),
            'modified' => get_post_modified_time('c', true, $post),
            'author' => (int) $post->post_author,
            'link' => get_permalink($post),
        ];

        if (!empty($job['include_content'])) {
            $data['content'] = apply_filters('the_content', $post->post_content);
        }
        if (!empty($job['include_excerpt'])) {
            $data['excerpt'] = apply_filters('the_excerpt', $post->post_excerpt);
        }
        if (!empty($job['include_featured'])) {
            $thumb_id = get_post_thumbnail_id($post);
            if ($thumb_id) {
                $img = wp_get_attachment_image_src($thumb_id, 'full');
                $data['featured_image'] = [
                    'id' => $thumb_id,
                    'url' => $img ? $img[0] : null,
                    'width' => $img ? $img[1] : null,
                    'height' => $img ? $img[2] : null,
                ];
            } else {
                $data['featured_image'] = null;
            }
        }

        if (!empty($job['include_meta'])) {
            $meta = get_post_meta($post->ID);
            // Flatten single-value metas.
            $sanitized = [];
            foreach ($meta as $key => $values) {
                $sanitized[$key] = (count($values) === 1) ? maybe_unserialize($values[0]) : array_map('maybe_unserialize', $values);
            }
            $data['meta'] = $sanitized;
        }

        if (!empty($job['include_acf']) && function_exists('get_fields')) {
            $acf = get_fields($post->ID);
            $data['acf'] = $acf ?: new \stdClass();
        }

        return $data;
    }

    private function build_user_payload($user_id, array $job) {
        $user = get_userdata($user_id);
        if (!$user) {
            return [];
        }

        $data = [
            'id' => (int) $user->ID,
            'username' => $user->user_login,
            'email' => $user->user_email,
            'display_name' => $user->display_name,
            'first_name' => get_user_meta($user->ID, 'first_name', true),
            'last_name' => get_user_meta($user->ID, 'last_name', true),
            'roles' => array_values((array) $user->roles),
            'registered' => $user->user_registered ? gmdate('c', strtotime($user->user_registered)) : null,
            'url' => $user->user_url,
        ];

        if (!empty($job['include_meta'])) {
            $raw = get_user_meta($user->ID);
            $meta = [];
            foreach ($raw as $key => $vals) {
                $meta[$key] = (count($vals) === 1) ? maybe_unserialize($vals[0]) : array_map('maybe_unserialize', $vals);
            }
            $data['meta'] = $meta;
        }

        if (!empty($job['include_acf']) && function_exists('get_fields')) {
            // ACF user fields are stored under 'user_{$ID}'
            $acf = get_fields('user_' . $user->ID);
            $data['acf'] = $acf ?: new \stdClass();
        }

        return $data;
    }
}

new EPJ_Plugin();
