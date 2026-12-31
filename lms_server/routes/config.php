const mysql = require("mysql2/promise");

const db = mysql.createPool({
  host: "sql304.infinityfree.com",
  user: "if0_40079571",
  password: "fkefnBs6rO",
  database: "if0_40079571_ionox"
});

module.exports = db;
