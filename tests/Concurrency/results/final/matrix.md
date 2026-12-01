| Configuration | Small / suite fixtures | Large fixture (p1L) |
|---|---|---|
| MySQL 5.7.44 | **130 / 130** | **37 / 37** |
| MariaDB OFF | **130 / 130** | **37 / 37** |
| MariaDB ON | **130 / 130** | **37 / 37** |

**phase1**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| S1 | ✓ | ✓ | ✓ | waits 1 |
| S2 | ✓ | ✓ | ✓ | waits 1 |
| S3 | ✓ | ✓ | ✓ | waits 1 |
| S3b | ✓ | ✓ | ✓ | waits 1 |
| S4 | ✓ | ✓ | ✓ | waits 1 |
| S5 | ✓ | ✓ | ✓ | waits 1 |
| S5b | ✓ | ✓ | ✓ | waits 1 |
| S6 | ✓ | ✓ | ✓ | waits 1 |
| S7 | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 2 |
| S7b | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 2 |
| S8 | ✓ | ✓ | ✓ | waits 1 |
| S9 | ✓ | ✓ | ✓ | waits 1 |

**phase1b**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | MySQL 5.7.44 (large) | MariaDB OFF (large) | MariaDB ON (large) | Evidence (MySQL) |
|---|---|---|---|---|---|---|---|
| G1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| G2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| G3 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| G4 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| G5 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| G6 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| D1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| D2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| D3 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| D4 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| R1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| R2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| R3 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| R4 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| R5 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| R6 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| P1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| P2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| P3 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| P4 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| P5 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| GF1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 2 |

**phase1c**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | MySQL 5.7.44 (large) | MariaDB OFF (large) | MariaDB ON (large) | Evidence (MySQL) |
|---|---|---|---|---|---|---|---|
| U1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| U2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| U3 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| U4 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| U5 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| U6 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| U7 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| U8 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| V1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| V2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| W1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 13 |
| W2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 13 |
| W3 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 13 |
| W4 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| W5 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 14 |

**phase3**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| FC1 | ✓ | ✓ | ✓ | waits 1 |
| FC2 | ✓ | ✓ | ✓ | waits 1 |
| FC3 | ✓ | ✓ | ✓ | waits 1 |
| FC4 | ✓ | ✓ | ✓ | waits 1 |
| FC4b | ✓ | ✓ | ✓ | waits 1 |
| FC5 | ✓ | ✓ | ✓ | waits 1 |
| FC6 | ✓ | ✓ | ✓ | waits 1 |
| FC7 | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 2 |
| FC7b | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 2 |
| FC8 | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 2 |
| FC9 | ✓ | ✓ | ✓ | — |

**phase4**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| A1 | ✓ | ✓ | ✓ | waits 1 |
| A2 | ✓ | ✓ | ✓ | waits 1 |
| A3 | ✓ | ✓ | ✓ | waits 1 |
| A4 | ✓ | ✓ | ✓ | waits 1 |
| A5 | ✓ | ✓ | ✓ | waits 1 |
| B1c | ✓ | ✓ | ✓ | — |
| B2c | ✓ | ✓ | ✓ | — |
| B1 | ✓ | ✓ | ✓ | waits 1 |
| B1b | ✓ | ✓ | ✓ | waits 1 |
| B2 | ✓ | ✓ | ✓ | waits 1 |
| B2b | ✓ | ✓ | ✓ | waits 1 |
| B3 | ✓ | ✓ | ✓ | waits 1 |
| B4 | ✓ | ✓ | ✓ | waits 1 |

**corrections**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| D31 | ✓ | ✓ | ✓ | — |
| D32a | ✓ | ✓ | ✓ | waits 1 |
| D32b | ✓ | ✓ | ✓ | waits 1 |
| D32c | ✓ | ✓ | ✓ | waits 1 |
| D32d | ✓ | ✓ | ✓ | waits 1 |

**phase5**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| F1 | ✓ | ✓ | ✓ | waits 1 |
| F2 | ✓ | ✓ | ✓ | waits 1 |
| F2b | ✓ | ✓ | ✓ | waits 1 |
| F3 | ✓ | ✓ | ✓ | waits 1 |
| F3b | ✓ | ✓ | ✓ | waits 1 |
| F4 | ✓ | ✓ | ✓ | waits 1 |
| F4b | ✓ | ✓ | ✓ | waits 1 |
| F5 | ✓ | ✓ | ✓ | waits 1 |
| F5b | ✓ | ✓ | ✓ | waits 1 |
| F6 | ✓ | ✓ | ✓ | waits 1 |
| F6b | ✓ | ✓ | ✓ | waits 1 |
| F7 | ✓ | ✓ | ✓ | waits 1 |
| F7b | ✓ | ✓ | ✓ | waits 1 |
| F8 | ✓ | ✓ | ✓ | waits 1 |
| F8b | ✓ | ✓ | ✓ | waits 1 |
| F9 | ✓ | ✓ | ✓ | waits 1 |
| F10 | ✓ | ✓ | ✓ | — |

**phase6a**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| D36a | ✓ | ✓ | ✓ | — |
| D36b | ✓ | ✓ | ✓ | — |
| D36c | ✓ | ✓ | ✓ | — |
| D36d | ✓ | ✓ | ✓ | — |

**phase6b**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| X1 | ✓ | ✓ | ✓ | waits 1 |
| X2 | ✓ | ✓ | ✓ | waits 1 |
| X2b | ✓ | ✓ | ✓ | waits 1 |
| X3 | ✓ | ✓ | ✓ | waits 1 |
| X3b | ✓ | ✓ | ✓ | waits 1 |
| X4 | ✓ | ✓ | ✓ | waits 1 |
| X4b | ✓ | ✓ | ✓ | waits 1 |
| X5 | ✓ | ✓ | ✓ | waits 1 |
| X5b | ✓ | ✓ | ✓ | waits 1 |
| X6 | ✓ | ✓ | ✓ | waits 1 |
| X7 | ✓ | ✓ | ✓ | waits 1 |
| X7b | ✓ | ✓ | ✓ | waits 1 |
| X8 | ✓ | ✓ | ✓ | — |
| X8b | ✓ | ✓ | ✓ | waits 1 |
| X9 | ✓ | ✓ | ✓ | waits 1 |
| X9b | ✓ | ✓ | ✓ | waits 1 |
| X10 | ✓ | ✓ | ✓ | waits 1 |
| X11 | ✓ | ✓ | ✓ | — |

**phase6c**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| C1 | ✓ | ✓ | ✓ | — |
| C2 | ✓ | ✓ | ✓ | — |
| C3 | ✓ | ✓ | ✓ | waits 1 |

**d37**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| D37a | ✓ | ✓ | ✓ | — |
| D37b | ✓ | ✓ | ✓ | — |
| D37c | ✓ | ✓ | ✓ | — |
| D37d | ✓ | ✓ | ✓ | — |
| D37e | ✓ | ✓ | ✓ | — |

**d39**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| D39a | ✓ | ✓ | ✓ | — |
| D39b | ✓ | ✓ | ✓ | — |
| D39c | ✓ | ✓ | ✓ | — |
| D39d | ✓ | ✓ | ✓ | — |
| D39e | ✓ | ✓ | ✓ | — |
