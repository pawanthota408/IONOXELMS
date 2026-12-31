// firebase-config.js

// Import Firebase SDK
import { initializeApp } from "https://www.gstatic.com/firebasejs/11.0.1/firebase-app.js";
import { getDatabase, ref, set, onValue, push, update } from "https://www.gstatic.com/firebasejs/11.0.1/firebase-database.js";

// Your Firebase Config (we will paste your values here next)
const firebaseConfig = {
  apiKey: "AIzaSyCHZdYEZGz183EgavNCxh85Ty5kjHxWyok",
  authDomain: "lms-webiner.firebaseapp.com",
  databaseURL: "https://lms-webiner-default-rtdb.firebaseio.com",
  projectId: "lms-webiner",
  storageBucket: "lms-webiner.firebasestorage.app",
  messagingSenderId: "675618475172",
  appId: "1:675618475172:web:df4a9e1fe0d137ca8cea31",
  measurementId: "G-CJPT1P9MCM"
};

// Initialize Firebase
export const app = initializeApp(firebaseConfig);
export const db = getDatabase(app);
export const dbRef = (path) => ref(db, path);
