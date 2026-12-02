SELECT u.id, u.name, COUNT(a.id) AS total_hadir
FROM users u
JOIN absensis a ON a.user_id = u.id
WHERE a.status = 'H'
GROUP BY u.id, u.name;
