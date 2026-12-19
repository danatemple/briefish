-- The app connects as a plain role with CREATEDB, like the role Laravel Cloud injects,
-- so nothing passes locally only because it ran as a superuser.
CREATE ROLE briefish LOGIN PASSWORD 'briefish' CREATEDB;
CREATE DATABASE briefish_landlord OWNER briefish;
