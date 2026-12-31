<?php
// --- CONFIGURATION ---
ini_set('display_errors', 1);
error_reporting(E_ALL);
define('ACCESS', true);
session_start();
require_once "config.php";

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'trainer') {
    header("Location: ../index.php"); exit;
}

$assignment_id = isset($_GET['assignment_id']) ? intval($_GET['assignment_id']) : 0;

// --- HANDLE DELETE ---
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    $stmt = $conn->prepare("DELETE FROM assignment_questions WHERE id = ? AND assignment_id = ?");
    $stmt->bind_param("ii", $delete_id, $assignment_id);
    $stmt->execute();
    header("Location: add_questions.php?assignment_id=$assignment_id&msg=deleted");
    exit;
}

// --- HANDLE UPDATE (FROM MODAL) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_question'])) {
    $q_id = intval($_POST['q_id']);
    $question = trim($_POST['question']);
    $type = $_POST['type']; 
    $marks = intval($_POST['marks']);
    $options_json = null;
    $correct_option = "";
    $correct_answer = "";

    if ($type === 'MCQ') {
        $opts = ['A' => $_POST['opt_a'], 'B' => $_POST['opt_b'], 'C' => $_POST['opt_c'], 'D' => $_POST['opt_d']];
        $options_json = json_encode($opts);
        $correct_option = $_POST['correct_option'];
    } else {
        $correct_answer = trim($_POST['sample_answer']);
    }

    $sql = "UPDATE assignment_questions SET question=?, type=?, options=?, correct_answer=?, correct_option=?, marks=? WHERE id=? AND assignment_id=?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sssssiii", $question, $type, $options_json, $correct_answer, $correct_option, $marks, $q_id, $assignment_id);
    $stmt->execute();
    header("Location: add_questions.php?assignment_id=$assignment_id&msg=updated");
    exit;
}

// --- HANDLE NEW INSERT ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_question'])) {
    $question = trim($_POST['question']);
    $type = $_POST['type']; 
    $marks = intval($_POST['marks']);
    $options_json = null;
    $correct_option = "";
    $correct_answer = "";

    if ($type === 'MCQ') {
        $opts = ['A' => $_POST['opt_a'], 'B' => $_POST['opt_b'], 'C' => $_POST['opt_c'], 'D' => $_POST['opt_d']];
        $options_json = json_encode($opts);
        $correct_option = $_POST['correct_option'];
    } else {
        $correct_answer = trim($_POST['sample_answer']);
    }

    $sql = "INSERT INTO assignment_questions (assignment_id, question, type, options, correct_answer, correct_option, marks) VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("isssssi", $assignment_id, $question, $type, $options_json, $correct_answer, $correct_option, $marks);
    $stmt->execute();
    header("Location: add_questions.php?assignment_id=$assignment_id&success=1");
    exit;
}

// Fetch assignment info
$stmt = $conn->prepare("SELECT title, total_marks FROM assignments WHERE id = ?");
$stmt->bind_param("i", $assignment_id);
$stmt->execute();
$assignment = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Fetch questions
$q_list = $conn->query("SELECT * FROM assignment_questions WHERE assignment_id = $assignment_id ORDER BY id ASC");
$questions_array = [];
$current_total = 0;
while($row = $q_list->fetch_assoc()){
    $questions_array[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assignment Builder | Ionoxe LMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f8fafc; }
        [x-cloak] { display: none !important; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
    </style>
</head>
<body class="text-slate-900 h-screen flex flex-col md:flex-row overflow-hidden" 
      x-data="{ 
        qType: 'MCQ', 
        editModal: false, 
        editData: {id: 0, question: '', type: 'MCQ', marks: 5, opt_a: '', opt_b: '', opt_c: '', opt_d: '', correct_option: 'A', correct_answer: ''},
        openEdit(q) {
            this.editData.id = q.id;
            this.editData.question = q.question;
            this.editData.type = q.type;
            this.editData.marks = q.marks;
            if(q.type === 'MCQ') {
                let opts = JSON.parse(q.options);
                this.editData.opt_a = opts.A;
                this.editData.opt_b = opts.B;
                this.editData.opt_c = opts.C;
                this.editData.opt_d = opts.D;
                this.editData.correct_option = q.correct_option;
            } else {
                this.editData.correct_answer = q.correct_answer;
            }
            this.editModal = true;
        }
      }">

    <aside class="hidden md:flex flex-col w-72 bg-white border-r border-slate-200 h-full z-20">
        <div class="h-16 flex items-center px-6 border-b border-slate-100">
            <span class="text-lg font-bold text-indigo-600 tracking-tight">Ionoxe LMS</span>
        </div>
        <nav class="flex-1 py-6 px-4 space-y-4">
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                <p class="text-[10px] font-bold text-slate-400 uppercase mb-1">Module</p>
                <h4 class="text-sm font-bold text-slate-900 leading-tight"><?= htmlspecialchars($assignment['title']) ?></h4>
            </div>
            <a href="assignments.php" class="flex items-center gap-3 px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 rounded-xl transition">
                <i data-lucide="layout-dashboard" class="w-4 h-4"></i> Save & Exit
            </a>
        </nav>
    </aside>

    <main class="flex-1 flex flex-col h-full relative overflow-hidden">
        <header class="bg-white border-b border-slate-200 h-14 flex items-center justify-between px-8 shrink-0 z-20">
            <h1 class="text-lg font-bold text-slate-800">Assignment Builder</h1>
            <div class="bg-indigo-50 text-indigo-600 px-4 py-1.5 rounded-full text-xs font-bold border border-indigo-100">
                Total Marks Cap: <?= $assignment['total_marks'] ?>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-8 bg-slate-50/50 no-scrollbar pb-40">
            <div class="max-w-6xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-8">
                
                <div class="lg:col-span-5">
                    <div class="sticky top-0">
                        <form method="POST" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-6">
                            <h2 class="text-lg font-bold text-slate-900 border-b border-slate-100 pb-4">New Question</h2>
                            <div>
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Type</label>
                                <div class="grid grid-cols-2 gap-2">
                                    <button type="button" @click="qType = 'MCQ'" :class="qType === 'MCQ' ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'border-slate-200'" class="py-2 border-2 rounded-xl text-xs font-bold transition-all">MCQ</button>
                                    <button type="button" @click="qType = 'Descriptive'" :class="qType === 'Descriptive' ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'border-slate-200'" class="py-2 border-2 rounded-xl text-xs font-bold transition-all">Descriptive</button>
                                </div>
                                <input type="hidden" name="type" :value="qType">
                            </div>
                            <div>
                                <textarea name="question" required rows="3" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none text-sm" placeholder="Question description..."></textarea>
                            </div>

                            <div x-show="qType === 'MCQ'" x-cloak class="space-y-4">
                                <div class="grid grid-cols-2 gap-3">
                                    <input type="text" name="opt_a" placeholder="Option A" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm outline-none">
                                    <input type="text" name="opt_b" placeholder="Option B" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm outline-none">
                                    <input type="text" name="opt_c" placeholder="Option C" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm outline-none">
                                    <input type="text" name="opt_d" placeholder="Option D" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm outline-none">
                                </div>
                                <select name="correct_option" class="w-full px-4 py-2 bg-indigo-600 text-white font-bold rounded-xl text-sm cursor-pointer">
                                    <option value="A">Set Correct: A</option>
                                    <option value="B">Set Correct: B</option>
                                    <option value="C">Set Correct: C</option>
                                    <option value="D">Set Correct: D</option>
                                </select>
                            </div>

                            <div x-show="qType === 'Descriptive'" x-cloak>
                                <textarea name="sample_answer" rows="3" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm" placeholder="Sample Reference answer..."></textarea>
                            </div>

                            <div class="flex items-center gap-4">
                                <div class="flex-1">
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest">Points</label>
                                    <input type="number" name="marks" value="10" class="w-full text-lg font-bold outline-none text-indigo-600">
                                </div>
                                <button type="submit" name="add_question" class="bg-slate-900 text-white px-6 py-3 rounded-xl font-bold text-sm hover:bg-black transition shadow-lg">Save Question</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="lg:col-span-7">
                    <h2 class="text-xl font-bold text-slate-900 mb-6 flex items-center gap-2">
                        Assignment Preview <span class="bg-slate-200 text-slate-600 text-[10px] px-2 py-0.5 rounded-full uppercase font-bold"><?= count($questions_array) ?> Items</span>
                    </h2>
                    
                    <div class="space-y-4">
                        <?php foreach($questions_array as $q): $current_total += $q['marks']; ?>
                            <div class="bg-white border border-slate-200 p-5 rounded-2xl shadow-sm hover:border-indigo-300 transition-all group">
                                <div class="flex justify-between items-start mb-3">
                                    <div class="flex gap-2">
                                        <span class="text-[10px] font-bold text-indigo-600 bg-indigo-50 px-2 py-0.5 rounded border border-indigo-100 uppercase"><?= $q['type'] ?></span>
                                        <span class="text-[10px] font-bold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-100 uppercase">Ans: <?= $q['correct_option'] ?><?= $q['correct_answer'] ?></span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-bold text-slate-400 mr-2"><?= $q['marks'] ?> Pts</span>
                                        <div class="flex gap-1">
                                            <button @click="openEdit(<?= htmlspecialchars(json_encode($q)) ?>)" class="p-1.5 text-slate-400 hover:text-indigo-600 hover:bg-indigo-50 rounded-lg transition">
                                                <i data-lucide="edit-3" class="w-4 h-4"></i>
                                            </button>
                                            <a href="add_questions.php?assignment_id=<?= $assignment_id ?>&delete_id=<?= $q['id'] ?>" 
                                               onclick="return confirm('Delete this question?')"
                                               class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition">
                                                <i data-lucide="trash-2" class="w-4 h-4"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                <p class="text-sm font-semibold text-slate-800 leading-relaxed"><?= htmlspecialchars($q['question']) ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="mt-12 p-6 bg-white rounded-2xl border border-slate-200">
                        <div class="flex justify-between mb-3 text-xs font-bold text-slate-500 uppercase">
                            <span>Total Allocation</span>
                            <span class="<?= $current_total > $assignment['total_marks'] ? 'text-rose-600' : 'text-indigo-600' ?>">
                                <?= $current_total ?> / <?= $assignment['total_marks'] ?>
                            </span>
                        </div>
                        <div class="w-full h-3 bg-slate-100 rounded-full overflow-hidden shadow-inner">
                            <div class="h-full transition-all duration-500 <?= $current_total > $assignment['total_marks'] ? 'bg-rose-500' : 'bg-indigo-600' ?>" 
                                 style="width: <?= min(100, ($current_total / $assignment['total_marks']) * 100) ?>%"></div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <div x-show="editModal" x-cloak class="fixed inset-0 z-[100] overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
            <div x-show="editModal" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="fixed inset-0 transition-opacity bg-slate-900/60 backdrop-blur-sm" @click="editModal = false"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            
            <div x-show="editModal" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" class="inline-block overflow-hidden text-left align-bottom transition-all transform bg-white rounded-3xl shadow-2xl sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                    <h3 class="text-lg font-bold text-slate-800">Edit Question</h3>
                    <button @click="editModal = false" class="text-slate-400 hover:text-slate-600"><i data-lucide="x" class="w-5 h-5"></i></button>
                </div>
                
                <form method="POST" class="p-6 space-y-5">
                    <input type="hidden" name="q_id" :value="editData.id">
                    <input type="hidden" name="type" :value="editData.type">
                    
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Question Text</label>
                        <textarea name="question" x-model="editData.question" required rows="3" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none text-sm focus:border-indigo-500"></textarea>
                    </div>

                    <div x-show="editData.type === 'MCQ'" class="space-y-4">
                        <div class="grid grid-cols-2 gap-3">
                            <input type="text" name="opt_a" x-model="editData.opt_a" placeholder="A" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm outline-none">
                            <input type="text" name="opt_b" x-model="editData.opt_b" placeholder="B" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm outline-none">
                            <input type="text" name="opt_c" x-model="editData.opt_c" placeholder="C" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm outline-none">
                            <input type="text" name="opt_d" x-model="editData.opt_d" placeholder="D" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm outline-none">
                        </div>
                        <select name="correct_option" x-model="editData.correct_option" class="w-full px-4 py-2 bg-indigo-600 text-white font-bold rounded-xl text-sm">
                            <option value="A">Set Correct: A</option>
                            <option value="B">Set Correct: B</option>
                            <option value="C">Set Correct: C</option>
                            <option value="D">Set Correct: D</option>
                        </select>
                    </div>

                    <div x-show="editData.type === 'Descriptive'">
                        <textarea name="sample_answer" x-model="editData.correct_answer" rows="3" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm" placeholder="Keywords..."></textarea>
                    </div>

                    <div class="flex items-center gap-4 border-t border-slate-100 pt-6">
                        <div class="flex-1">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest">Points</label>
                            <input type="number" name="marks" x-model="editData.marks" class="w-full text-lg font-bold outline-none text-indigo-600">
                        </div>
                        <button type="submit" name="update_question" class="bg-indigo-600 text-white px-8 py-3 rounded-xl font-bold text-sm shadow-lg hover:bg-indigo-700 transition">Update Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script> lucide.createIcons(); </script>
</body>
</html>