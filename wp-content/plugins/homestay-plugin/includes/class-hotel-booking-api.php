<?php
defined('ABSPATH') || exit;
final class Hotel_Booking_Api {
    private const BASE_URL='https://api-integration-hotel.kiotviet.vn/public/';
    public function request(string $path,string $method='GET',?array $body=null): array { $key=(string)get_option('hotel_booking_public_api_key',''); if($key==='') throw new RuntimeException('Chưa cấu hình PublicApiKey KiotViet.'); $args=['method'=>$method,'timeout'=>15,'headers'=>['PublicApiKey'=>$key,'Accept'=>'application/json']]; if($body!==null){$args['headers']['Content-Type']='application/json';$args['body']=wp_json_encode($body);} $response=wp_remote_request(self::BASE_URL.ltrim($path,'/'),$args); if(is_wp_error($response)) throw new RuntimeException($response->get_error_message()); $status=(int)wp_remote_retrieve_response_code($response); $data=json_decode((string)wp_remote_retrieve_body($response),true); if($status<200||$status>=300||!is_array($data)) throw new RuntimeException('KiotViet trả về lỗi '.$status.'.'); return $data; }
    public function branches(): array { return $this->request('branches?pageSize=100&pageIndex=1'); }
    public function room_classes(int $branchId,string $start,string $end): array { return $this->request('room-class?'.http_build_query(['branchIds[]'=>$branchId,'startDate'=>$start,'endDate'=>$end,'pageSize'=>100,'pageIndex'=>1])); }
    public function create_order(array $payload): array { return $this->request('order','POST',$payload); }
}
