CREATE TABLE IF NOT EXISTS video_timestamps (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    video_time_seconds DECIMAL(10, 3) NOT NULL,
    title VARCHAR(255) NOT NULL,
    `information` TEXT NOT NULL,
    latitude DECIMAL(10, 7) NULL,
    longitude DECIMAL(10, 7) NULL,
    PRIMARY KEY (id),
    INDEX idx_video_timestamps_time (video_time_seconds)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS video_timestamp_content (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    timestamp_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    caption VARCHAR(255) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    INDEX idx_video_timestamp_content_order (timestamp_id, sort_order),
    CONSTRAINT fk_video_timestamp_content_timestamp
        FOREIGN KEY (timestamp_id) REFERENCES video_timestamps (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS video_timestamp_information_images (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    timestamp_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    caption VARCHAR(255) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    INDEX idx_video_timestamp_information_images_order (timestamp_id, sort_order),
    CONSTRAINT fk_video_timestamp_information_images_timestamp
        FOREIGN KEY (timestamp_id) REFERENCES video_timestamps (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
