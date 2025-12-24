<?php
/*
Plugin Name: Random Image Poster to Telegram
Description: Плагин для выбора случайных 10 изображений и их постинга в Telegram.
Version: 2.3
Author: Servolk56
*/

// Поле для создания ссылки на настройки в описании плагина
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'rip_tg_plugin_action_links');

function rip_tg_plugin_action_links($links) {
    $settings_link = '<a href="options-general.php?page=rip-tg-settings">Настройки</a>';
    array_unshift($links, $settings_link);
    return $links;
}

// Регистрация страницы настроек плагина
add_action('admin_menu', 'rip_tg_plugin_menu');
function rip_tg_plugin_menu() {
    add_options_page('Random Image Poster Settings', 'Random Image Poster', 'manage_options', 'rip-tg-settings', 'rip_tg_settings_page');
}

// Новый файл лога для отправленных изображений
define('POSTED_LOG_FILE', plugin_dir_path(__FILE__) . 'posted_log.txt');

/**
 * Функция для логирования
 * 
 * @param string $message Сообщение для логирования
 * @param string $file_name Имя файла лога (по умолчанию log.txt)
 */
function rip_tg_log($message, $file_name = 'log.txt') {
    $log_file = plugin_dir_path(__FILE__) . $file_name;
    $date = date('Y-m-d H:i:s');
    $entry = "[$date] $message" . PHP_EOL;
    file_put_contents($log_file, $entry, FILE_APPEND);

    $lines = file($log_file, FILE_IGNORE_NEW_LINES);
    if (count($lines) > 1000) {
        $lines = array_slice($lines, -1000);
        file_put_contents($log_file, implode(PHP_EOL, $lines) . PHP_EOL);
    }
}

/**
 * Отправка изображения в Telegram
 * 
 * @param int $attachment_id ID вложения
 * @return bool Статус успеха отправки
 */
function rip_tg_send_image($attachment_id) {
    $bot_token = get_option('tg_bot_token');
    $channel_id = get_option('tg_channel_id');
    $image_url = wp_get_attachment_url($attachment_id);
    $file_name = basename($image_url);

    // Проверка, был ли файл уже отправлен
    $posted_log_content = file_exists(POSTED_LOG_FILE) ? file_get_contents(POSTED_LOG_FILE) : '';
    if (strpos($posted_log_content, $file_name) !== false) {
        rip_tg_log("Файл '$file_name' уже был отправлен.", 'posted_log.txt');
        return false;
    }

    $post_id = get_post_field('post_parent', $attachment_id);
    $post_url = get_permalink($post_id);
    $post_title = get_the_title($post_id);

    $caption = "Ссылка на запись: <a href=\"$post_url\" target=\"_blank\">$post_title</a>";

    $response = wp_remote_post("https://api.telegram.org/bot$bot_token/sendPhoto", [
        'body' => [
            'chat_id' => $channel_id,
            'photo' => $image_url,
            'caption' => $caption,
            'parse_mode' => 'HTML'
        ],
    ]);

    if (is_wp_error($response)) {
        $error_message = $response->get_error_message();
        rip_tg_log("Файл '$file_name' не отправлен. Ошибка: $error_message", 'log.txt');
        return false;
    }

    $body = wp_remote_retrieve_body($response);
    $result = json_decode($body, true);

    if ($result['ok']) {
        rip_tg_log("Файл '$file_name' отправлен успешно.", 'log.txt');
        rip_tg_log($file_name, 'posted_log.txt');
        return true;
    } else {
        rip_tg_log("Файл '$file_name' не отправлен. Ошибка: " . $result['description'], 'log.txt');
        return false;
    }
}

/**
 * Получение времени следующего репоста
 * 
 * @return string Время следующего запланированного постинга
 */
function rip_tg_get_next_post_time() {
    $next_schedule = wp_next_scheduled('telegram_rnd_img_posting');
    if ($next_schedule) {
        return date('Y-m-d H:i:s', $next_schedule);
    }
    return 'Не запланировано';
}

function rip_tg_settings_page() {
    ?>
    <div class="wrap">
        <h1>Настройки Random Image Poster</h1>
        <form method="post" action="options.php">
            <?php
            settings_fields('rip_tg_settings_group');
            do_settings_sections('rip-tg-settings');
            ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row">Имя бота</th>
                    <td>
                        <?php rip_tg_bot_name_callback(); ?>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row">Токен бота Telegram</th>
                    <td>
                        <?php rip_tg_bot_token_callback(); ?>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row">Проверить бота Telegram</th>
                    <td>
                        <input type="button" class="button" value="Проверить подключение" onclick="testTelegramBot()">
                        <p id="test-bot-result"></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row">ID канала Telegram</th>
                    <td>
                        <?php rip_tg_channel_id_callback(); ?>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row">Отправить тестовое сообщение</th>
                    <td>
                        <input type="button" class="button" value="Отправить сообщение" onclick="sendTestMessage()">
                        <p id="test-message-result"></p>
                    </td>
                </tr>
            </table>

            <h2>Настройки Cron</h2>
            <table class="form-table">
                <?php
                foreach (['Понедельник', 'Вторник', 'Среда', 'Четверг', 'Пятница', 'Суббота', 'Воскресенье'] as $day) {
                    ?>
                    <tr valign="top">
                        <th scope="row"><?php echo $day; ?></th>
                        <td>
                            <?php rip_tg_cron_day_callback($day); ?>
                        </td>
                    </tr>
                    <?php
                }
                ?>
            </table>

            <?php submit_button(); ?>
        </form>

        <h2>Следующее время репоста</h2>
        <table class="form-table">
            <tr valign="top">
                <th scope="row">Следующий репост</th>
                <td id="next-post-time"><?php echo rip_tg_get_next_post_time(); ?></td>
            </tr>
        </table>
        <h2>Текущее время</h2>
        <table class="form-table">
            <tr valign="top">
                <th scope="row">Текущее время</th>
                <td id="current-site-time"><?php echo esc_html(current_time('Y-m-d H:i:s')); ?></td>
            </tr>
        </table>

        <h2>Проверка отправки изображений</h2>
        <button class="button" onclick="sendRandomImages()">Отправить 10 случайных изображений</button>
        <br><br>

        <h2>Лог записей</h2>
        <div style="border: 1px solid #ccc; padding: 10px; height: 300px; overflow-y: scroll;">
            <pre id="log-content"><?php
                $log_file = plugin_dir_path(__FILE__) . 'log.txt';
                if (file_exists($log_file)) {
                    echo esc_html(file_get_contents($log_file));
                } else {
                    echo 'Лог файл не найден.';
                }
            ?></pre>
        </div>
        <button class="button" onclick="clearLog()">Очистить лог</button>

        <script type="text/javascript">
        function testTelegramBot() {
            jQuery.post(ajaxurl, {'action': 'test_bot_connection'}, function(response) {
                document.getElementById('test-bot-result').innerText = response;
            });
        }

        function sendTestMessage() {
            jQuery.post(ajaxurl, {'action': 'send_test_message'}, function(response) {
                document.getElementById('test-message-result').innerText = response;
            });
        }

        function sendRandomImages() {
            jQuery.post(ajaxurl, {'action': 'send_random_images'}, function(response) {
                alert(response);
            });
        }

        function clearLog() {
            jQuery.post(ajaxurl, {'action': 'clear_log'}, function(response) {
                document.getElementById('log-content').innerText = 'Лог очищен.';
            });
        }
        </script>
    </div>
    <?php
}

// Регистрация настроек плагина
add_action('admin_init', 'rip_tg_register_settings');
function rip_tg_register_settings() {
    register_setting('rip_tg_settings_group', 'tg_bot_name');
    register_setting('rip_tg_settings_group', 'tg_bot_token');
    register_setting('rip_tg_settings_group', 'tg_channel_id');

    foreach (['Понедельник', 'Вторник', 'Среда', 'Четверг', 'Пятница', 'Суббота', 'Воскресенье'] as $day) {
        $day_key = strtolower($day);
        register_setting('rip_tg_settings_group', "cron_{$day_key}_enabled");
        register_setting('rip_tg_settings_group', "cron_{$day_key}_interval");
        register_setting('rip_tg_settings_group', "cron_{$day_key}_start_time");
        register_setting('rip_tg_settings_group', "cron_{$day_key}_end_time");
    }
}

function rip_tg_bot_token_callback() {
    $value = esc_attr(get_option('tg_bot_token'));
    echo '<input type="text" name="tg_bot_token" value="' . $value . '" />';
}

function rip_tg_bot_name_callback() {
    $value = esc_attr(get_option('tg_bot_name'));
    echo '<input type="text" name="tg_bot_name" value="' . $value . '" placeholder="@" />';
    echo '<p class="description">Имя бота начинается со значка @</p>';
}

function rip_tg_channel_id_callback() {
    $value = esc_attr(get_option('tg_channel_id'));
    echo '<input type="text" name="tg_channel_id" value="' . $value . '" />';
}

function rip_tg_cron_day_callback($day) {
    $day_key = strtolower($day);
    $enabled = esc_attr(get_option("cron_{$day_key}_enabled"));
    $interval = esc_attr(get_option("cron_{$day_key}_interval"));
    $start_time = esc_attr(get_option("cron_{$day_key}_start_time"));
    $end_time = esc_attr(get_option("cron_{$day_key}_end_time"));

    echo '
    Постить изображения через каждые <input type="number" name="cron_' . $day_key . '_interval" value="' . esc_attr($interval) . '" /> минут
    в период с <input type="time" name="cron_' . $day_key . '_start_time" value="' . esc_attr($start_time) . '" />
    до <input type="time" name="cron_' . $day_key . '_end_time" value="' . esc_attr($end_time) . '" />
    <input type="checkbox" name="cron_' . $day_key . '_enabled" value="1" ' . checked(1, $enabled, false) . ' />';
}

// AJAX-обработчик для отправки случайных изображений
add_action('wp_ajax_send_random_images', 'rip_tg_send_random_images');
function rip_tg_send_random_images() {
    rip_tg_post_images();
    echo 'Отправка завершена. Проверьте лог для деталей.';
    wp_die();
}

// AJAX-обработчик для очистки лога
add_action('wp_ajax_clear_log', 'rip_tg_clear_log');
function rip_tg_clear_log() {
    $log_file = plugin_dir_path(__FILE__) . 'log.txt';
    if (file_exists($log_file)) {
        file_put_contents($log_file, '');
        echo 'Лог очищен.';
    } else {
        echo 'Лог файл не найден.';
    }
    wp_die();
}

// AJAX-обработчик для проверки подключения бота
add_action('wp_ajax_test_bot_connection', 'rip_tg_test_bot_connection');
function rip_tg_test_bot_connection() {
    $bot_token = get_option('tg_bot_token');
    $response = wp_remote_get("https://api.telegram.org/bot$bot_token/getMe");

    if (is_wp_error($response)) {
        $message = 'Ошибка подключения: ' . $response->get_error_message();
        rip_tg_log($message);
        echo $message;
    } else {
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body);
        if ($result->ok) {
            $message = 'Бот успешно подключен: ' . $result->result->username;
            rip_tg_log($message);
            echo $message;
        } else {
            $message = 'Ошибка: ' . $result->description;
            rip_tg_log($message);
            echo $message;
        }
    }
    wp_die();
}

// AJAX-обработчик для отправки тестового сообщения
add_action('wp_ajax_send_test_message', 'rip_tg_send_test_message');
function rip_tg_send_test_message() {
    $bot_token = get_option('tg_bot_token');
    $channel_id = get_option('tg_channel_id');
    $response = wp_remote_post("https://api.telegram.org/bot$bot_token/sendMessage", [
        'body' => [
            'chat_id' => $channel_id,
            'text' => 'Тестовое сообщение из WordPress!',
        ],
    ]);

    if (is_wp_error($response)) {
        $message = 'Ошибка: ' . $response->get_error_message();
        rip_tg_log($message);
        echo $message;
    } else {
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body);
        if ($result->ok) {
            $message = 'Тестовое сообщение успешно отправлено.';
            rip_tg_log($message);
            echo $message;
        } else {
            $message = 'Ошибка: ' . $result->description;
            rip_tg_log($message);
            echo $message;
        }
    }
    wp_die();
}

// Функция для постинга изображений
function rip_tg_post_images() {
    global $wpdb;
    $attachments = $wpdb->get_results("
        SELECT ID FROM $wpdb->posts
        WHERE post_type = 'attachment'
        AND post_mime_type LIKE 'image/%'
        ORDER BY RAND()
        LIMIT 10
    ");

    foreach ($attachments as $attachment) {
        sleep(rand(1, 8)); // Задержка от 1 до 8 секунд
        rip_tg_send_image($attachment->ID);
    }
}

// Регистрация задачи cron при активации и деактивации
register_activation_hook(__FILE__, 'rip_tg_activation');
function rip_tg_activation() {
    // Очистка старых задач
    wp_clear_scheduled_hook('telegram_rnd_img_posting');
    
    // Регистрация новой 30-минутной задачи
    if (!wp_next_scheduled('telegram_rnd_img_posting')) {
        wp_schedule_event(time(), 'every_thirty_minutes', 'telegram_rnd_img_posting');
    }
}

add_action('telegram_rnd_img_posting', 'rip_tg_cron');

function rip_tg_cron() {
    $current_day = strtolower(date('l')); // e.g., "monday"
    $days_map = [
        'monday' => 'понедельник', 'tuesday' => 'вторник', 
        'wednesday' => 'среда', 'thursday' => 'четверг', 
        'friday' => 'пятница', 'saturday' => 'суббота', 
        'sunday' => 'воскресенье'
    ];
    
    if (isset($days_map[$current_day])) {
        $day_ru = $days_map[$current_day];

        if (get_option("cron_{$day_ru}_enabled")) {
            $current_time = current_time('H:i');
            $start_time = get_option("cron_{$day_ru}_start_time");
            $end_time = get_option("cron_{$day_ru}_end_time");

            if ($current_time >= $start_time && $current_time <= $end_time) {
                rip_tg_post_images();
            }
        }
    }
}

// Регистрация нового пользовательского интервала для Cron
add_filter('cron_schedules', 'rip_tg_custom_cron_schedules');
function rip_tg_custom_cron_schedules($schedules) {
    // Добавление интервала в 30 минут
    $schedules['every_thirty_minutes'] = array(
        'interval' => 1800, // 30 минут * 60 секунд
        'display' => __('Every 30 Minutes')
    );

    foreach ([
        'понедельник', 'вторник', 'среда', 
        'четверг', 'пятница', 'суббота', 'воскресенье'
    ] as $day_ru) {
        $interval = get_option("cron_{$day_ru}_interval") ?: 5;
        $schedules["custom_{$day_ru}_cron_interval"] = array(
            'interval' => $interval * 60,
            'display' => __("Every $interval minutes")
        );
    }
    return $schedules;
}

register_deactivation_hook(__FILE__, 'rip_tg_deactivation');
function rip_tg_deactivation() {
    wp_clear_scheduled_hook('telegram_rnd_img_posting');
}
?>