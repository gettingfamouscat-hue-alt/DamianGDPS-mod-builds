CREATE TABLE IF NOT EXISTS versus2_docs (
 space VARCHAR(100) CHARACTER SET ascii NOT NULL,
 id VARCHAR(100) CHARACTER SET ascii NOT NULL,
 body MEDIUMTEXT NOT NULL,
 revision BIGINT NOT NULL DEFAULT 1,
 PRIMARY KEY(space,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS versus2_sessions (
 tokenHash CHAR(64) CHARACTER SET ascii PRIMARY KEY,
 accountID INT NOT NULL,
 expiresAt INT NOT NULL,
 KEY account_expiry(accountID,expiresAt)
) ENGINE=InnoDB;
INSERT IGNORE INTO versus2_docs(space,id,body) VALUES ('system','mutex','{}');
