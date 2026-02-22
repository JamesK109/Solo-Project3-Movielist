CREATE TABLE IF NOT EXISTS movies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(80) NOT NULL,
  genre VARCHAR(40) NOT NULL,
  year INT NOT NULL,
  rating DECIMAL(3,1) NULL,
  watched TINYINT(1) NOT NULL DEFAULT 0,
  image_url VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  INDEX idx_title (title),
  INDEX idx_genre (genre),
  INDEX idx_year (year),
  INDEX idx_rating (rating),
  INDEX idx_watched (watched)
);