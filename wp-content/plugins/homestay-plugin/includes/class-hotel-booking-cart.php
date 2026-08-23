<?php
defined('ABSPATH') || exit;
final class Hotel_Booking_Cart {
    private int $branchId; private int $counterType; private string $checkInTime; private string $checkOutTime; private array $roomClasses = [];
    public function __construct(int $branchId, int $counterType, string $checkInTime, string $checkOutTime) { if ($branchId <= 0 || !in_array($counterType, [1,2,3], true) || strtotime($checkInTime) === false || strtotime($checkOutTime) === false || strtotime($checkInTime) >= strtotime($checkOutTime)) throw new InvalidArgumentException('Thông tin đặt phòng không hợp lệ.'); $this->branchId=$branchId; $this->counterType=$counterType; $this->checkInTime=$checkInTime; $this->checkOutTime=$checkOutTime; }
    public function add(int $id, int $quantity, string $name, int|float $price, int $version, string $note=''): void { if ($id<=0 || $quantity<=0 || $price<0 || $version<0) throw new InvalidArgumentException('Hạng phòng không hợp lệ.'); $this->roomClasses[]=['id'=>$id,'quantity'=>$quantity,'price'=>$price,'note'=>$note,'version'=>$version,'name'=>$name]; }
    public function quantity(): int { return array_sum(array_column($this->roomClasses,'quantity')); }
    public function to_kiotviet_selection(): array { return ['branchId'=>$this->branchId,'counterType'=>$this->counterType,'checkInTime'=>$this->checkInTime,'checkOutTime'=>$this->checkOutTime,'roomClasses'=>array_map(static fn($room)=>['id'=>$room['id'],'quantity'=>$room['quantity'],'price'=>$room['price'],'note'=>$room['note'],'version'=>$room['version']],$this->roomClasses)]; }
}
