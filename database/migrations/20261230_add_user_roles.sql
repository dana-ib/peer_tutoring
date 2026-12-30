CREATE TABLE IF NOT EXISTS user_roles (
  user_id BIGINT UNSIGNED NOT NULL,
  role ENUM('student','tutor','admin') NOT NULL,
  assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, role),
  INDEX idx_user_roles_role_user (role, user_id),
  CONSTRAINT fk_user_roles_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO user_roles (user_id, role)
SELECT id, 'student'
FROM users;

INSERT IGNORE INTO user_roles (user_id, role)
SELECT id, role
FROM users
WHERE role IN ('tutor', 'admin');
