# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Recording of every attempt of a queue job: UUID, class, queue, waiting time, duration, status and failure.
- Percentiles, failure rate, failure groups, counts per job class, slowest attempts, longest waits and pruning.
- The `queue:insights` command with tables and JSON.
- Initial project structure from the factory utility template.
