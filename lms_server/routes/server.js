const express = require("express");
const app = express();

const studentAssignments = require("./routes/studentAssignments");

app.use(express.json());
app.use("/api/student", studentAssignments);

app.listen(3000, () => {
  console.log("Server running on port 3000");
});
