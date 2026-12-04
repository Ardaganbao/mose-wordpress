<?php

/**
 * Abilities of the Reports, for the WordPress Abilities API (WordPress 6.9 or later).
 *
 * They let an AI client such as Claude, connected through the WordPress MCP Adapter plugin, list the
 * reports and read one. Both only read: they never change a report. Only a user who may read
 * private posts (an Administrator or an Editor) can run them, as for the private reports in the
 * admin. On a site without the Abilities API the hooks below never fire, so nothing changes there.
 *
 * Loaded by multi-block.php. Keep this file valid PHP 7.0: it is loaded on every site.
 */

if (!defined('WPINC')) {
    die;
}

add_action('wp_abilities_api_categories_init', function () {
    wp_register_ability_category('ardareport', array(
        'label'       => 'Reports',
        'description' => 'Read the MOSE reports (Report post type) of this site.',
    ));
});

add_action('wp_abilities_api_init', function () {
    // readonly: the abilities change nothing. mcp.public: the MCP Adapter offers them to its clients.
    $meta = array(
        'show_in_rest' => true,
        'annotations'  => array(
            'readonly'    => true,
            'destructive' => false,
            'idempotent'  => true,
        ),
        'mcp'          => array('public' => true),
    );

    $report_properties = array(
        'id'         => array('type' => 'integer', 'description' => 'Report id.'),
        'slug'       => array('type' => 'string', 'description' => 'Report slug, as in its link, e.g. eurover-report-2026-12-01.'),
        'title'      => array('type' => 'string', 'description' => 'Report title.'),
        'date'       => array('type' => 'string', 'description' => 'Publication date, YYYY-MM-DD.'),
        'modified'   => array('type' => 'string', 'description' => 'Last change, YYYY-MM-DD HH:MM:SS, site time.'),
        'status'     => array('type' => 'string', 'description' => 'private or publish.'),
        'categories' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'Category names, usually the client.'),
        'customer'   => array('type' => 'string', 'description' => 'Customer set in the report information, empty if none.'),
        'link'       => array('type' => 'string', 'description' => 'Link to the report page.'),
    );

    wp_register_ability('ardareport/list-reports', array(
        'label'               => 'List reports',
        'description'         => 'Lists the reports, newest first, with their id, slug, title, date, categories and customer. Filter by client (category, customer or title), by words in the title and by date. Read one with ardareport/get-report.',
        'category'            => 'ardareport',
        'input_schema'        => array(
            'type'                 => 'object',
            'properties'           => array(
                'client'   => array(
                    'type'        => 'string',
                    'description' => 'Client name, e.g. Eurover. Matches the report category and its sub-categories, the customer, and words in the title.',
                ),
                'search'   => array(
                    'type'        => 'string',
                    'description' => 'Words that must appear in the title, e.g. health check.',
                ),
                'after'    => array(
                    'type'        => 'string',
                    'pattern'     => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$',
                    'description' => 'Only reports on or after this date, YYYY-MM-DD.',
                ),
                'before'   => array(
                    'type'        => 'string',
                    'pattern'     => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$',
                    'description' => 'Only reports on or before this date, YYYY-MM-DD.',
                ),
                'per_page' => array(
                    'type'        => 'integer',
                    'minimum'     => 1,
                    'maximum'     => 100,
                    'default'     => 20,
                    'description' => 'Reports per page, 1 to 100. Default 20.',
                ),
                'page'     => array(
                    'type'        => 'integer',
                    'minimum'     => 1,
                    'default'     => 1,
                    'description' => 'Page number. Default 1.',
                ),
            ),
            'additionalProperties' => false,
        ),
        'output_schema'       => array(
            'type'       => 'object',
            'properties' => array(
                'total'   => array('type' => 'integer', 'description' => 'Number of reports that match.'),
                'pages'   => array('type' => 'integer', 'description' => 'Number of pages.'),
                'page'    => array('type' => 'integer', 'description' => 'This page.'),
                'reports' => array(
                    'type'  => 'array',
                    'items' => array('type' => 'object', 'properties' => $report_properties),
                ),
            ),
        ),
        'execute_callback'    => 'ardareport_ability_list_reports',
        'permission_callback' => 'ardareport_ability_can_read',
        'meta'                => $meta,
    ));

    wp_register_ability('ardareport/get-report', array(
        'label'               => 'Get a report',
        'description'         => 'Returns one report by its id or slug (or its link): title, date, categories, customer, report information (title, context, author) and its content. Find the id or slug with ardareport/list-reports.',
        'category'            => 'ardareport',
        'input_schema'        => array(
            'type'                 => 'object',
            'properties'           => array(
                'id'     => array(
                    'type'        => 'integer',
                    'minimum'     => 1,
                    'description' => 'Report id, from ardareport/list-reports.',
                ),
                'slug'   => array(
                    'type'        => 'string',
                    'description' => 'Report slug, e.g. eurover-report-2026-12-01, or the link of the report.',
                ),
                'format' => array(
                    'type'        => 'string',
                    'enum'        => array('markdown', 'text', 'html'),
                    'default'     => 'markdown',
                    'description' => 'markdown (default): the content as written in the editor. text: the page as it is shown, blocks filled in, as plain text with tables as tab-separated rows. html: the page as it is shown, in HTML.',
                ),
            ),
            'additionalProperties' => false,
        ),
        'output_schema'       => array(
            'type'       => 'object',
            'properties' => array_merge($report_properties, array(
                'report_title' => array('type' => 'string', 'description' => 'Title field of the report information.'),
                'context'      => array('type' => 'string', 'description' => 'Context field of the report information.'),
                'author'       => array('type' => 'string', 'description' => 'Author name.'),
                'format'       => array('type' => 'string', 'description' => 'Format of content.'),
                'content'      => array('type' => 'string', 'description' => 'The report content in that format.'),
            )),
        ),
        'execute_callback'    => 'ardareport_ability_get_report',
        'permission_callback' => 'ardareport_ability_can_read',
        'meta'                => $meta,
    ));
});

// The reports are private: the abilities need the right to read private reports.
function ardareport_ability_can_read()
{
    $type = get_post_type_object(sanitize_key(ARDAREPORT_POST_TYPE));
    return $type && current_user_can($type->cap->read_private_posts);
}

function ardareport_ability_statuses()
{
    return array('publish', 'private');
}

// ardareport/list-reports
function ardareport_ability_list_reports($input = null)
{
    $input    = is_array($input) ? $input : array();
    $client   = isset($input['client']) ? trim((string) $input['client']) : '';
    $search   = isset($input['search']) ? trim((string) $input['search']) : '';
    $per_page = isset($input['per_page']) ? max(1, min(100, (int) $input['per_page'])) : 20;
    $page     = isset($input['page']) ? max(1, (int) $input['page']) : 1;

    $args = array(
        'post_type'           => sanitize_key(ARDAREPORT_POST_TYPE),
        'post_status'         => ardareport_ability_statuses(),
        'perm'                => 'readable',
        'posts_per_page'      => $per_page,
        'paged'               => $page,
        'orderby'             => 'date',
        'order'               => 'DESC',
        'ignore_sticky_posts' => true,
    );

    if ($client !== '') {
        $ids = ardareport_ability_client_report_ids($client);
        if (empty($ids)) {
            return array('total' => 0, 'pages' => 0, 'page' => $page, 'reports' => array());
        }
        $args['post__in'] = $ids;
    }
    if ($search !== '') {
        $args['s']              = $search;
        $args['search_columns'] = array('post_title');
    }

    $dates = array();
    if (!empty($input['after'])) {
        $dates['after'] = (string) $input['after'];
    }
    if (!empty($input['before'])) {
        $dates['before'] = (string) $input['before'];
    }
    if (!empty($dates)) {
        $dates['inclusive'] = true;
        $args['date_query'] = array($dates);
    }

    $query   = new WP_Query($args);
    $reports = array();
    foreach ($query->posts as $report) {
        $reports[] = ardareport_ability_summary($report);
    }

    return array(
        'total'   => (int) $query->found_posts,
        'pages'   => (int) $query->max_num_pages,
        'page'    => $page,
        'reports' => $reports,
    );
}

// The ids of the reports of a client: in a category named after the client (or one of its
// sub-categories), with the client as Customer, or with the client's name in their title (some
// reports have no category).
function ardareport_ability_client_report_ids($client)
{
    $base = array(
        'post_type'      => sanitize_key(ARDAREPORT_POST_TYPE),
        'post_status'    => ardareport_ability_statuses(),
        'perm'           => 'readable',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
    );
    $ids = array();

    $term_ids = array();
    $terms    = get_terms(array('taxonomy' => 'category', 'hide_empty' => false));
    if (!is_wp_error($terms)) {
        foreach ($terms as $term) {
            $name = html_entity_decode($term->name, ENT_QUOTES, 'UTF-8');
            if ($term->slug === sanitize_title($client) || 0 === strcasecmp($name, $client)) {
                $term_ids[] = (int) $term->term_id;
            }
        }
    }
    if (!empty($term_ids)) {
        $query = new WP_Query($base + array(
            'tax_query' => array(array(
                'taxonomy'         => 'category',
                'field'            => 'term_id',
                'terms'            => $term_ids,
                'include_children' => true,
            )),
        ));
        $ids = array_merge($ids, $query->posts);
    }

    $customers = new WP_Query(array(
        'post_type'      => sanitize_key(ARDACUSTOMER_POST_TYPE),
        'post_status'    => array('publish', 'private'),
        'title'          => $client,
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ));
    if (!empty($customers->posts)) {
        $query = new WP_Query($base + array(
            'meta_query' => array(array(
                'key'     => ARDAREPORT_Client_META_KEY,
                'value'   => array_map('strval', $customers->posts),
                'compare' => 'IN',
            )),
        ));
        $ids = array_merge($ids, $query->posts);
    }

    $query = new WP_Query($base + array(
        's'              => $client,
        'search_columns' => array('post_title'),
    ));
    $ids = array_merge($ids, $query->posts);

    return array_values(array_unique(array_map('intval', $ids)));
}

// What both abilities say about a report.
function ardareport_ability_summary($report)
{
    $categories = array();
    foreach (get_the_category($report->ID) as $term) {
        $categories[] = html_entity_decode($term->name, ENT_QUOTES, 'UTF-8');
    }

    $customer_id = (int) get_post_meta($report->ID, ARDAREPORT_Client_META_KEY, true);
    $customer    = $customer_id ? get_post($customer_id) : null;

    return array(
        'id'         => (int) $report->ID,
        'slug'       => (string) $report->post_name,
        'title'      => html_entity_decode(get_the_title($report), ENT_QUOTES, 'UTF-8'),
        'date'       => (string) get_the_date('Y-m-d', $report),
        'modified'   => (string) get_post_modified_time('Y-m-d H:i:s', false, $report),
        'status'     => (string) $report->post_status,
        'categories' => $categories,
        'customer'   => $customer ? html_entity_decode(get_the_title($customer), ENT_QUOTES, 'UTF-8') : '',
        'link'       => (string) get_permalink($report),
    );
}

// ardareport/get-report
function ardareport_ability_get_report($input = null)
{
    $input  = is_array($input) ? $input : array();
    $format = isset($input['format']) ? (string) $input['format'] : 'markdown';
    if (!in_array($format, array('markdown', 'text', 'html'), true)) {
        $format = 'markdown';
    }

    $report = ardareport_ability_find_report($input);
    if (is_wp_error($report)) {
        return $report;
    }
    if (!current_user_can('read_post', $report->ID)) {
        return new WP_Error('ardareport_forbidden', 'You are not allowed to read this report.');
    }

    $result                 = ardareport_ability_summary($report);
    $result['report_title'] = (string) get_post_meta($report->ID, ARDAREPORT_Title_META_KEY, true);
    $result['context']      = (string) get_post_meta($report->ID, ARDAREPORT_CONTEXT_META_KEY, true);
    $result['author']       = (string) get_the_author_meta('display_name', $report->post_author);
    $result['format']       = $format;
    $result['content']      = ardareport_ability_content($report, $format);

    return $result;
}

function ardareport_ability_find_report($input)
{
    $post_type = sanitize_key(ARDAREPORT_POST_TYPE);
    $report    = null;

    if (!empty($input['id'])) {
        $report = get_post((int) $input['id']);
    } elseif (!empty($input['slug'])) {
        $found  = get_posts(array(
            'name'           => ardareport_ability_slug_from((string) $input['slug']),
            'post_type'      => $post_type,
            'post_status'    => ardareport_ability_statuses(),
            'posts_per_page' => 1,
        ));
        $report = empty($found) ? null : $found[0];
    } else {
        return new WP_Error('ardareport_missing_report', 'Give the id or the slug of the report.');
    }

    if (!$report instanceof WP_Post || $report->post_type !== $post_type
        || !in_array($report->post_status, ardareport_ability_statuses(), true)) {
        return new WP_Error('ardareport_not_found', 'No report with that id or slug.');
    }
    return $report;
}

// A slug, or a report link: https://site/?report=<slug> or https://site/reports/<slug>/.
function ardareport_ability_slug_from($value)
{
    $value = trim($value);
    if (strpos($value, '/') === false && strpos($value, '?') === false) {
        return sanitize_title($value);
    }

    $query = (string) wp_parse_url($value, PHP_URL_QUERY);
    if ($query !== '') {
        parse_str($query, $vars);
        $key = sanitize_key(ARDAREPORT_POST_TYPE);
        if (!empty($vars[$key]) && is_string($vars[$key])) {
            return sanitize_title($vars[$key]);
        }
    }

    $parts = explode('/', trim((string) wp_parse_url($value, PHP_URL_PATH), '/'));
    return sanitize_title(end($parts));
}

function ardareport_ability_content($report, $format)
{
    if ($format === 'markdown') {
        // The Markdown editor (wp-githuber-md) may keep the Markdown in post_content_filtered and
        // the HTML in post_content.
        $markdown = (string) $report->post_content_filtered;
        return $markdown !== '' ? $markdown : (string) $report->post_content;
    }

    // The page as WordPress shows it. The report blocks read the global $post, so set it while
    // the content is rendered, then put back the one that was there.
    $previous        = isset($GLOBALS['post']) ? $GLOBALS['post'] : null;
    $GLOBALS['post'] = $report;
    setup_postdata($report);
    $html = (string) apply_filters('the_content', $report->post_content);
    $GLOBALS['post'] = $previous;
    if ($previous instanceof WP_Post) {
        setup_postdata($previous);
    }

    return $format === 'html' ? $html : ardareport_ability_html_to_text($html);
}

// Plain text of the rendered page: one line per paragraph, heading or list item ("- "), and tables
// as tab-separated rows.
function ardareport_ability_html_to_text($html)
{
    $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html);
    // The Markdown tables come with a newline after each tag, which would put every cell on its
    // own line: drop the spaces around the table tags first.
    $html = preg_replace('#\s*(</?(?:table|caption|colgroup|col|thead|tbody|tfoot|tr|th|td)\b[^>]*>)\s*#i', '$1', $html);
    $html = preg_replace('#<br\s*/?>#i', "\n", $html);
    $html = preg_replace('#</t[dh]>(?=<t[dh][\s>])#i', "\t", $html);
    $html = preg_replace('#<table\b[^>]*>#i', "\n", $html);
    $html = preg_replace('#<li\b[^>]*>\s*#i', '- ', $html);
    $html = preg_replace('#</li>\s*#i', "\n", $html);
    $html = preg_replace('#</(tr|p|div|h[1-6]|pre|table|ul|ol|blockquote|section|figure|header|footer)>#i', "\n", $html);

    $text = html_entity_decode(wp_strip_all_tags($html, false), ENT_QUOTES, 'UTF-8');
    $text = preg_replace("/[ \t]+\n/", "\n", $text);
    $text = preg_replace("/\n{3,}/", "\n\n", $text);

    return trim($text);
}
