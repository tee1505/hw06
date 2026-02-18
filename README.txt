# Cat Popular API (พร้อมใช้งาน)

ไฟล์ในโฟลเดอร์นี้ต้องอยู่ "โฟลเดอร์เดียวกัน" บนโฮส:
- cat.php
- database.php
- cat_manage_api.html
- cat_form_api.html
- cat_front_api.html

## ขั้นตอนติดตั้ง
1) อัปโหลดไฟล์ทั้งหมดขึ้นโฮส (โฟลเดอร์เดียวกัน)
2) เปิด phpMyAdmin > SQL แล้วรันไฟล์ `schema.sql`
3) เปิด `cat_manage_api.html` แล้วลองเพิ่ม/แก้ไขรายการ พร้อมอัปโหลดรูป
4) เปิด `cat_front_api.html` รูปต้องขึ้นแน่นอน

## หมายเหตุ
- ระบบนี้เก็บรูปใน DB (image_blob/image_mime) และแสดงรูปผ่าน:
  cat.php?image=1&id=XX
- ถ้าแก้ไขรายการเดิมแล้วเลือกไฟล์ใหม่:
  หน้า form จะเรียก POST action=update_image ให้อัตโนมัติ
