-- AlterTable: segment enum -> VARCHAR (mevcut deger metinleri korunur)
ALTER TABLE `vehicles` MODIFY `segment` VARCHAR(40) NOT NULL DEFAULT 'SEDAN';

-- CreateTable
CREATE TABLE `vehicle_segments` (
    `id` INTEGER NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(40) NOT NULL,
    `label` VARCHAR(60) NOT NULL,
    `sort_order` INTEGER NOT NULL DEFAULT 0,
    `active` BOOLEAN NOT NULL DEFAULT true,
    `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),

    UNIQUE INDEX `vehicle_segments_code_key`(`code`),
    INDEX `vehicle_segments_active_idx`(`active`),
    PRIMARY KEY (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
