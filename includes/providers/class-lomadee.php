<?php
/**
 * Lomadee Provider Class - FIXED VERSION
 * Implements Lomadee API with proper filtering and pagination
 */

namespace CouponImporter\Providers;

if (!defined('ABSPATH')) {
    exit;
}

class Lomadee {

    private $api_base_url = 'https://api-beta.lomadee.com.br';
    private $logger;
    private $rate_limit_delay = 6000000; // 6 segundos entre requisições (10 req/min)
    private $last_request_time = 0;

    public function __construct() {
        $this->logger = new \CouponImporter\Logger();
    }

    public function get_name() {
        return 'lomadee';
    }

    public function get_label() {
        return 'Lomadee';
    }

    public function get_settings_fields() {
        return array(
            'api_key' => array(
                'label' => __('App Token', '7k-coupons-importer'),
                'type' => 'text',
                'required' => true,
                'description' => __('Seu App Token da Lomadee (obtido no painel de desenvolvedor)', '7k-coupons-importer')
            ),
            'source_id' => array(
                'label' => __('Source ID', '7k-coupons-importer'),
                'type' => 'text',
                'required' => true,
                'description' => __('Seu Source ID / ID de afiliado da Lomadee', '7k-coupons-importer')
            ),
            'import_limit' => array(
                'label' => __('Limite de Importação', '7k-coupons-importer'),
                'type' => 'number',
                'default' => 50,
                'description' => __('Número máximo de cupons por importação (Recomendado: 50-200)', '7k-coupons-importer')
            ),
            'max_pages' => array(
                'label' => __('Máximo de Páginas', '7k-coupons-importer'),
                'type' => 'number',
                'default' => 5,
                'description' => __('Número máximo de páginas a buscar (1-10, recomendado: 5 para evitar muitas requisições)', '7k-coupons-importer')
            ),
            'page_size' => array(
                'label' => __('Itens por Página', '7k-coupons-importer'),
                'type' => 'number',
                'default' => 50,
                'description' => __('Número de itens por página (10-100, padrão: 50)', '7k-coupons-importer')
            ),
            'types_filter' => array(
                'label' => __('Tipos de Campanha', '7k-coupons-importer'),
                'type' => 'select',
                'default' => 'all',
                'options' => array(
                    'all' => __('Todos os tipos', '7k-coupons-importer'),
                    'GenericCoupon' => __('Cupom Genérico', '7k-coupons-importer'),
                    'PersonalCoupon' => __('Cupom Pessoal', '7k-coupons-importer'),
                    'Offer' => __('Oferta', '7k-coupons-importer'),
                    'GenericCoupon,PersonalCoupon' => __('Cupons (Genérico + Pessoal)', '7k-coupons-importer'),
                    'GenericCoupon,Offer' => __('Cupom Genérico + Oferta', '7k-coupons-importer'),
                    'PersonalCoupon,Offer' => __('Cupom Pessoal + Oferta', '7k-coupons-importer')
                ),
                'description' => __('Tipo de campanha a importar', '7k-coupons-importer')
            ),
            'offer_type_filter' => array(
                'label' => __('Tipo de Oferta', '7k-coupons-importer'),
                'type' => 'select',
                'default' => 'Url',
                'options' => array(
                    '' => __('Todos', '7k-coupons-importer'),
                    'Url' => __('URL (links automáticos)', '7k-coupons-importer'),
                    'Spreadsheet' => __('Planilha (requer geração manual)', '7k-coupons-importer')
                ),
                'description' => __('Tipo de oferta (Url gera links automaticamente)', '7k-coupons-importer')
            ),
            'status_filter' => array(
                'label' => __('Status da Campanha', '7k-coupons-importer'),
                'type' => 'select',
                'default' => 'onTime',
                'options' => array(
                    '' => __('Todos', '7k-coupons-importer'),
                    'onTime' => __('Ativas (no prazo)', '7k-coupons-importer'),
                    'expired' => __('Expiradas', '7k-coupons-importer'),
                    'scheduled' => __('Agendadas', '7k-coupons-importer')
                ),
                'description' => __('Status da campanha', '7k-coupons-importer')
            ),
            'is_highlight' => array(
                'label' => __('Apenas Destaques', '7k-coupons-importer'),
                'type' => 'checkbox',
                'default' => 0,
                'description' => __('Importar apenas campanhas em destaque', '7k-coupons-importer')
            ),
            'organization_ids' => array(
                'label' => __('IDs de Organizações', '7k-coupons-importer'),
                'type' => 'text',
                'required' => false,
                'description' => __('IDs de marcas/organizações separados por vírgula (opcional)', '7k-coupons-importer')
            ),
            'categories_filter' => array(
                'label' => __('Categorias', '7k-coupons-importer'),
                'type' => 'text',
                'required' => false,
                'description' => __('Categorias separadas por vírgula (opcional)', '7k-coupons-importer')
            ),
            'name_search' => array(
                'label' => __('Buscar por Nome', '7k-coupons-importer'),
                'type' => 'text',
                'required' => false,
                'description' => __('Buscar campanhas por nome (opcional)', '7k-coupons-importer')
            ),
            'enable_cron' => array(
                'label' => __('Importação Automática', '7k-coupons-importer'),
                'type' => 'checkbox',
                'default' => 0,
                'description' => __('Ativar importação automática via cron', '7k-coupons-importer')
            ),
            'cron_schedule' => array(
                'label' => __('Frequência', '7k-coupons-importer'),
                'type' => 'select',
                'default' => 'daily',
                'options' => array(
                    'hourly' => __('A cada hora', '7k-coupons-importer'),
                    'twicedaily' => __('Duas vezes ao dia', '7k-coupons-importer'),
                    'daily' => __('Diariamente', '7k-coupons-importer')
                ),
                'description' => __('Com que frequência executar a importação automática', '7k-coupons-importer')
            )
        );
    }

    public function validate_settings($settings) {
        if (empty($settings['api_key'])) {
            return false;
        }

        if (empty($settings['source_id'])) {
            return false;
        }

        return true;
    }

    public function test_connection($settings) {
        if (empty($settings['source_id'])) {
            return new \WP_Error('missing_source_id', __('Source ID não informado. Configure o Source ID nas configurações do provedor.', '7k-coupons-importer'));
        }

        $endpoint = '/affiliate/campaigns';
        $response = $this->make_api_request($endpoint, $settings, array(
            'limit' => 1,
            'page' => 1
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        if (!isset($response['data'])) {
            return new \WP_Error('invalid_response', __('Resposta inválida da API', '7k-coupons-importer'));
        }

        return true;
    }

    public function get_coupons($settings, $limit = 100) {
        if ($limit === 100 && isset($settings['import_limit'])) {
            $limit = intval($settings['import_limit']);
        }

        if (empty($settings['source_id'])) {
            $this->logger->log('error', 'Lomadee: Source ID não informado. Abortando importação.');
            return new \WP_Error('missing_source_id', __('Source ID não informado. Configure o Source ID nas configurações do provedor.', '7k-coupons-importer'));
        }

        $this->logger->log('info', sprintf('Lomadee: Iniciando busca de ofertas, limite: %d', $limit));

        $all_coupons = array();
        $page = 1;
        
        // Configurações de paginação
        $page_size = isset($settings['page_size']) ? intval($settings['page_size']) : 50;
        $page_size = min(max($page_size, 10), 100); // Entre 10 e 100
        
        $max_pages = isset($settings['max_pages']) ? intval($settings['max_pages']) : 5;
        $max_pages = min(max($max_pages, 1), 10); // Entre 1 e 10

        // Construir parâmetros base
        $params = array(
            'limit' => $page_size,
            'page' => $page
        );

        // Filtro de tipos (types)
        if (!empty($settings['types_filter']) && $settings['types_filter'] !== 'all') {
            $params['types'] = $settings['types_filter'];
        }

        // Filtro de tipo de oferta (offerType)
        if (!empty($settings['offer_type_filter'])) {
            $params['offerType'] = $settings['offer_type_filter'];
        }

        // Filtro de status
        if (!empty($settings['status_filter'])) {
            $params['status'] = $settings['status_filter'];
        }

        // Filtro de destaque
        if (!empty($settings['is_highlight'])) {
            $params['isHighlight'] = true;
        }

        // Filtro de organizações (IDs)
        if (!empty($settings['organization_ids'])) {
            $org_ids = array_map('trim', explode(',', $settings['organization_ids']));
            $params['organizationIds'] = $org_ids;
        }

        // Filtro de categorias
        if (!empty($settings['categories_filter'])) {
            $categories = array_map('trim', explode(',', $settings['categories_filter']));
            $params['categories'] = $categories;
        }

        // Busca por nome
        if (!empty($settings['name_search'])) {
            $params['name'] = $settings['name_search'];
        }

        $this->logger->log('debug', 'Lomadee: Parâmetros de busca: ' . json_encode($params));

        $total_fetched = 0;
        $requests_made = 0;

        while (count($all_coupons) < $limit && $page <= $max_pages) {
            // Rate limiting (10 req/min = 6 segundos entre requisições)
            $this->apply_rate_limit();

            $this->logger->log('debug', sprintf('Lomadee: Buscando página %d/%d (limit: %d)', $page, $max_pages, $page_size));

            $params['page'] = $page;
            $endpoint = '/affiliate/campaigns';
            $response = $this->make_api_request($endpoint, $settings, $params);
            $requests_made++;

            if (is_wp_error($response)) {
                $this->logger->log('error', 'Lomadee: Erro na requisição: ' . $response->get_error_message());
                break;
            }

            if (!isset($response['data']) || !is_array($response['data'])) {
                $this->logger->log('warning', 'Lomadee: Resposta sem dados válidos');
                break;
            }

            $offers_data = $response['data'];
            $total_fetched += count($offers_data);
            
            $this->logger->log('debug', sprintf('Lomadee: Página %d - %d ofertas encontradas', $page, count($offers_data)));

            if (empty($offers_data)) {
                $this->logger->log('info', 'Lomadee: Nenhuma oferta encontrada nesta página, finalizando busca');
                break;
            }

            $parsed_coupons = $this->parse_coupons($offers_data);
            $new_coupons_count = count($parsed_coupons);

            $all_coupons = array_merge($all_coupons, $parsed_coupons);

            $this->logger->log('info', sprintf('Lomadee: Página %d/%d processada - %d ofertas adicionadas (total: %d/%d, requisições: %d)',
                $page,
                $max_pages,
                $new_coupons_count,
                count($all_coupons),
                $limit,
                $requests_made
            ));

            // Verificar se atingiu o limite
            if (count($all_coupons) >= $limit) {
                $this->logger->log('info', 'Lomadee: Limite de cupons atingido');
                break;
            }

            // Verificar se há mais páginas (via meta)
            if (isset($response['meta'])) {
                $current_page = isset($response['meta']['page']) ? intval($response['meta']['page']) : $page;
                $total_pages = isset($response['meta']['totalPages']) ? intval($response['meta']['totalPages']) : 0;
                
                $this->logger->log('debug', sprintf('Lomadee: Meta info - Página %d de %d', $current_page, $total_pages));
                
                if ($total_pages > 0 && $current_page >= $total_pages) {
                    $this->logger->log('info', 'Lomadee: Última página alcançada (via meta)');
                    break;
                }
            }

            // Se retornou menos itens que o page_size, provavelmente é a última página
            if (count($offers_data) < $page_size) {
                $this->logger->log('info', 'Lomadee: Última página detectada (menos itens que esperado)');
                break;
            }

            $page++;
        }

        $final_coupons = array_slice($all_coupons, 0, $limit);

        $this->logger->log('info', sprintf('Lomadee: Busca finalizada - %d ofertas buscadas da API, %d ofertas novas importadas, %d requisições feitas', 
            $total_fetched,
            count($final_coupons),
            $requests_made
        ));

        return $final_coupons;
    }

    /**
     * Aplica rate limiting de 10 requisições por minuto
     */
    private function apply_rate_limit() {
        $now = microtime(true);
        $time_since_last = ($now - $this->last_request_time) * 1000000; // em microsegundos
        
        if ($time_since_last < $this->rate_limit_delay) {
            $sleep_time = $this->rate_limit_delay - $time_since_last;
            $this->logger->log('debug', sprintf('Lomadee: Rate limit - aguardando %.2f segundos', $sleep_time / 1000000));
            usleep($sleep_time);
        }
        
        $this->last_request_time = microtime(true);
    }

    private function make_api_request($endpoint, $settings, $params = array()) {
        $start_time = microtime(true);

        $url = $this->api_base_url . $endpoint;

        if (!empty($params)) {
            // Tratamento especial para arrays em query params
            $query_parts = array();
            foreach ($params as $key => $value) {
                if (is_array($value)) {
                    foreach ($value as $item) {
                        $query_parts[] = urlencode($key) . '[]=' . urlencode($item);
                    }
                } else {
                    $query_parts[] = urlencode($key) . '=' . urlencode($value);
                }
            }
            $url .= '?' . implode('&', $query_parts);
        }

        $args = array(
            'timeout' => 60, // Aumentado para 60 segundos conforme doc
            'headers' => array(
                'x-api-key' => $settings['api_key'],
                'User-Agent' => 'WordPress/7K-Coupons-Importer',
                'Accept' => 'application/json'
            )
        );

        $this->logger->log('debug', sprintf('Lomadee API Request: %s', $url));

        $response = wp_remote_get($url, $args);
        $response_time = (microtime(true) - $start_time) * 1000;

        if (is_wp_error($response)) {
            $error_msg = $response->get_error_message();
            $this->logger->log_api_request('lomadee', $endpoint, 0, $response_time, $error_msg);
            $this->logger->log('error', sprintf('Lomadee request error: %s', $error_msg));
            return $response;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        $this->logger->log_api_request('lomadee', $endpoint, $response_code, $response_time);

        if ($response_code !== 200) {
            $error_message = sprintf('API returned status code: %d. Response: %s', $response_code, substr($body, 0, 500));
            $this->logger->log('error', 'Lomadee API Error: ' . $error_message);
            return new \WP_Error('api_error', $error_message);
        }

        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->logger->log('error', 'Lomadee JSON decode error: ' . json_last_error_msg());
            return new \WP_Error('json_error', 'Invalid JSON response: ' . json_last_error_msg());
        }

        $this->logger->log('debug', sprintf('Lomadee API Response: %d items, Response time: %.2fms',
            isset($data['data']) ? count($data['data']) : 0,
            $response_time
        ));

        return $data;
    }

    private function parse_coupons($api_coupons) {
        $parsed_coupons = array();

        if (!is_array($api_coupons)) {
            $this->logger->log('error', 'Lomadee parse_coupons: Expected array, got ' . gettype($api_coupons));
            return $parsed_coupons;
        }

        $this->logger->log('debug', sprintf('Lomadee: Parsing %d coupons', count($api_coupons)));

        $skipped_count = 0;

        foreach ($api_coupons as $index => $api_coupon) {
            if (!is_array($api_coupon)) {
                $this->logger->log('warning', sprintf('Lomadee: Coupon at index %d is not an array', $index));
                continue;
            }

            $external_id = $this->generate_external_id($api_coupon);

            if ($this->coupon_already_imported($external_id)) {
                $skipped_count++;
                $this->logger->log('debug', sprintf('Lomadee: Cupom "%s" (ID: %s) já importado, pulando...',
                    isset($api_coupon['name']) ? substr($api_coupon['name'], 0, 50) : 'N/A',
                    $external_id
                ));
                continue;
            }

            $parsed_coupon = $this->parse_single_coupon($api_coupon);
            if ($parsed_coupon) {
                $parsed_coupons[] = $parsed_coupon;
            }
        }

        $this->logger->log('info', sprintf('Lomadee: Successfully parsed %d out of %d coupons (%d skipped - already imported)',
            count($parsed_coupons),
            count($api_coupons),
            $skipped_count
        ));

        return $parsed_coupons;
    }

    private function coupon_already_imported($external_id) {
        global $wpdb;

        $imported_exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE p.post_type = 'imported_coupon'
            AND pm.meta_key = '_ci7k_external_id'
            AND pm.meta_value = %s",
            $external_id
        ));

        if ($imported_exists > 0) {
            return true;
        }

        $published_exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE p.post_type = 'coupon'
            AND pm.meta_key = '_ci7k_external_id'
            AND pm.meta_value = %s",
            $external_id
        ));

        return $published_exists > 0;
    }

    private function parse_single_coupon($api_coupon) {
        $coupon = array();

        $this->logger->log('debug', sprintf('Lomadee: Processando oferta - ID: %s, Nome: %s, Type: %s',
            $api_coupon['id'] ?? 'N/A',
            isset($api_coupon['name']) ? substr($api_coupon['name'], 0, 50) : 'N/A',
            $api_coupon['type'] ?? 'N/A'
        ));

        $coupon['title'] = isset($api_coupon['name']) ? sanitize_text_field($api_coupon['name']) : '';
        $coupon['description'] = isset($api_coupon['description']) ? sanitize_textarea_field($api_coupon['description']) : '';

        // Extrair link - prioridade: shortUrl > url
        $coupon['link'] = '';
        if (isset($api_coupon['channels']) && is_array($api_coupon['channels'])) {
            foreach ($api_coupon['channels'] as $channel) {
                if (isset($channel['shortUrl']) && !empty($channel['shortUrl'])) {
                    $coupon['link'] = esc_url_raw($channel['shortUrl']);
                    $this->logger->log('debug', sprintf('Lomadee: Link (shortUrl) encontrado: %s', substr($coupon['link'], 0, 50)));
                    break;
                } elseif (isset($channel['url']) && !empty($channel['url'])) {
                    $coupon['link'] = esc_url_raw($channel['url']);
                    $this->logger->log('debug', sprintf('Lomadee: Link (url) encontrado: %s', substr($coupon['link'], 0, 50)));
                    break;
                }
            }
        }

        // Se ainda não tem link, tentar campos alternativos
        if (empty($coupon['link'])) {
            if (isset($api_coupon['link']) && !empty($api_coupon['link'])) {
                $coupon['link'] = esc_url_raw($api_coupon['link']);
                $this->logger->log('debug', sprintf('Lomadee: Link (direto) encontrado: %s', substr($coupon['link'], 0, 50)));
            } elseif (isset($api_coupon['url']) && !empty($api_coupon['url'])) {
                $coupon['link'] = esc_url_raw($api_coupon['url']);
                $this->logger->log('debug', sprintf('Lomadee: Link (url direto) encontrado: %s', substr($coupon['link'], 0, 50)));
            }
        }

        // Extrair código
        $coupon['code'] = '';
        if (isset($api_coupon['value']) && !empty($api_coupon['value'])) {
            $coupon['code'] = sanitize_text_field($api_coupon['value']);
            $this->logger->log('debug', sprintf('Lomadee: Código encontrado: %s', $coupon['code']));
        }

        // Informações do anunciante/organização
        $coupon['advertiser'] = '';
        $coupon['advertiser_id'] = '';
        if (isset($api_coupon['organization'])) {
            if (isset($api_coupon['organization']['id'])) {
                $coupon['advertiser_id'] = sanitize_text_field($api_coupon['organization']['id']);
            }
            if (isset($api_coupon['organization']['name'])) {
                $coupon['advertiser'] = sanitize_text_field($api_coupon['organization']['name']);
            }
        }

        // Datas
        $coupon['start_date'] = '';
        $coupon['expiration'] = '';
        if (isset($api_coupon['period'])) {
            if (isset($api_coupon['period']['start'])) {
                $coupon['start_date'] = coupon_importer_parse_date($api_coupon['period']['start']);
            }
            if (isset($api_coupon['period']['end'])) {
                $coupon['expiration'] = coupon_importer_parse_date($api_coupon['period']['end']);
            }
        }

        $coupon['discount'] = $this->extract_discount($api_coupon);

        $coupon['tags'] = array();
        $coupon['category'] = array();

        // Categorias
        if (isset($api_coupon['categories']) && is_array($api_coupon['categories'])) {
            foreach ($api_coupon['categories'] as $category) {
                if (isset($category['name'])) {
                    $coupon['category'][] = sanitize_text_field($category['name']);
                }
            }
        }

        // Tags baseadas no tipo
        if (isset($api_coupon['type']) && !empty($api_coupon['type'])) {
            $coupon['tags'][] = sanitize_text_field($api_coupon['type']);
        }

        // Determinar tipo do cupom
        $coupon['coupon_type'] = !empty($coupon['code']) ? 1 : 3;

        $coupon['is_exclusive'] = 0;

        $coupon['deeplink'] = $coupon['link'];

        $coupon['external_id'] = $this->generate_external_id($api_coupon);

        // Tags adicionais
        if (!empty($coupon['code'])) {
            $coupon['tags'][] = 'cupom';
        } else {
            $coupon['tags'][] = 'oferta';
        }

        // Validação: título e link são obrigatórios
        if (empty($coupon['title'])) {
            $this->logger->log('warning', 'Lomadee: Oferta rejeitada - título vazio. ID: ' . ($api_coupon['id'] ?? 'N/A'));
            return null;
        }

        if (empty($coupon['link'])) {
            $this->logger->log('warning', sprintf('Lomadee: Oferta rejeitada - link vazio. Título: %s, Type: %s',
                substr($coupon['title'], 0, 50),
                $api_coupon['type'] ?? 'N/A'
            ));
            return null;
        }

        $this->logger->log('debug', sprintf('Lomadee: ✅ Oferta parseada - Título: %s, Código: %s, Link: %s',
            substr($coupon['title'], 0, 50),
            $coupon['code'] ?: 'N/A',
            substr($coupon['link'], 0, 50)
        ));

        return $coupon;
    }

    private function generate_external_id($api_coupon) {
        if (isset($api_coupon['id'])) {
            return 'lomadee_' . $api_coupon['id'];
        }

        $org_id = isset($api_coupon['organization']['id']) ? $api_coupon['organization']['id'] : '';
        $name = isset($api_coupon['name']) ? $api_coupon['name'] : '';

        if (!empty($org_id) && !empty($name)) {
            return 'lomadee_' . $org_id . '_' . substr(md5($name), 0, 8);
        }

        return 'lomadee_' . md5(serialize($api_coupon));
    }

    private function extract_discount($api_coupon) {
        if (isset($api_coupon['discount']) && !empty($api_coupon['discount'])) {
            return sanitize_text_field($api_coupon['discount']);
        }

        $text = ($api_coupon['name'] ?? '') . ' ' . ($api_coupon['description'] ?? '');

        if (preg_match('/(\d+)%\s*(off|desconto|discount)/i', $text, $matches)) {
            return $matches[1] . '% OFF';
        }

        if (preg_match('/R\$\s*(\d+(?:,\d{2})?)\s*(off|desconto|discount)/i', $text, $matches)) {
            return 'R$ ' . $matches[1] . ' OFF';
        }

        return '';
    }

    public function get_advertisers($settings) {
        return array();
    }

    public function get_categories($settings) {
        return array();
    }
}