CREATE DATABASE IF NOT EXISTS search_engine;
USE search_engine;

CREATE TABLE IF NOT EXISTS pages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    url TEXT NOT NULL,
    title TEXT,
    description TEXT,
    content LONGTEXT,
    last_indexed DATETIME,
    UNIQUE(url(255))
);

CREATE TABLE IF NOT EXISTS links (
    id INT AUTO_INCREMENT PRIMARY KEY,
    from_url TEXT NOT NULL,
    to_url TEXT NOT NULL,
    UNIQUE(from_url(255), to_url(255))
);
