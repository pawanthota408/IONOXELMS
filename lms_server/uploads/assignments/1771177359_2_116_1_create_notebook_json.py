import json

notebook = {
 "cells": [
  {
   "cell_type": "markdown",
   "metadata": {},
   "source": [
    "# Loan Approval Prediction Assignment\n",
    "## Course: Artificial Intelligence & Machine Learning\n",
    "### Topic: Supervised Learning – Classification\n",
    "### Algorithms: Random Forest, XGBoost\n",
    "\n",
    "**Problem Statement:**\n",
    "Banks receive thousands of loan applications every day. Manually reviewing each application is time-consuming and may lead to biased decisions.\n",
    "Your task is to build a machine learning model that predicts whether a loan application should be Approved or Rejected based on applicant details.\n",
    "\n",
    "**Dataset Description:**\n",
    "- **Gender**: Applicant gender\n",
    "- **Married**: Marital status\n",
    "- **Education**: Graduate / Not Graduate\n",
    "- **ApplicantIncome**: Applicant income\n",
    "- **CoapplicantIncome**: Co-applicant income\n",
    "- **LoanAmount**: Loan amount requested\n",
    "- **Credit_History**: Credit score (0 / 1)\n",
    "- **Property_Area**: Urban / Semiurban / Rural\n",
    "- **Loan_Status**: Target variable (Approved / Rejected)"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "# Install dependencies if not present\n",
    "!pip install pandas numpy matplotlib seaborn xgboost scikit-learn"
   ]
  },
  {
   "cell_type": "markdown",
   "metadata": {},
   "source": [
    "## Part A: Data Understanding & Preprocessing"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "import pandas as pd\n",
    "import numpy as np\n",
    "import matplotlib.pyplot as plt\n",
    "import seaborn as sns\n",
    "import warnings\n",
    "\n",
    "warnings.filterwarnings('ignore')\n",
    "\n",
    "# Load the dataset\n",
    "df = pd.read_csv('loan_data.csv')\n",
    "\n",
    "# Display first 5 rows\n",
    "print(\"First 5 rows:\")\n",
    "display(df.head())\n",
    "\n",
    "# Dataset shape\n",
    "print(\"\\nDataset shape:\", df.shape)\n",
    "\n",
    "# Column information\n",
    "print(\"\\nColumn information:\")\n",
    "print(df.info())\n",
    "\n",
    "# Identify missing values\n",
    "print(\"\\nMissing values:\")\n",
    "print(df.isnull().sum())"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "# Handle missing values\n",
    "# For categorical columns, we impute with mode.\n",
    "# For numerical columns, we impute with median/mean.\n",
    "\n",
    "# Categorical columns check\n",
    "categorical_missing = ['Gender', 'Married', 'Credit_History'] \n",
    "for col in categorical_missing:\n",
    "    if col in df.columns:\n",
    "        df[col].fillna(df[col].mode()[0], inplace=True)\n",
    "\n",
    "# Numerical columns check\n",
    "numerical_missing = ['LoanAmount']\n",
    "for col in numerical_missing:\n",
    "    if col in df.columns:\n",
    "        df[col].fillna(df[col].median(), inplace=True)\n",
    "\n",
    "print(\"\\nMissing values after handling:\")\n",
    "print(df.isnull().sum())"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "from sklearn.preprocessing import LabelEncoder\n",
    "\n",
    "# Encode categorical variables\n",
    "le = LabelEncoder()\n",
    "categorical_cols = ['Gender', 'Married', 'Education', 'Property_Area', 'Loan_Status']\n",
    "\n",
    "# Map to store logic for later\n",
    "mappings = {}\n",
    "\n",
    "for col in categorical_cols:\n",
    "    if col in df.columns:\n",
    "        df[col] = le.fit_transform(df[col])\n",
    "        # Store mapping\n",
    "        mappings[col] = dict(zip(le.classes_, le.transform(le.classes_)))\n",
    "        \n",
    "print(\"\\nCategory Mappings:\", mappings)\n",
    "print(\"\\nData after encoding:\")\n",
    "display(df.head())"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "from sklearn.preprocessing import StandardScaler\n",
    "\n",
    "# Feature Scaling\n",
    "scaler = StandardScaler()\n",
    "num_cols = ['ApplicantIncome', 'CoapplicantIncome', 'LoanAmount']\n",
    "\n",
    "df[num_cols] = scaler.fit_transform(df[num_cols])\n",
    "\n",
    "print(\"\\nData after scaling:\")\n",
    "display(df.head())"
   ]
  },
  {
   "cell_type": "markdown",
   "metadata": {},
   "source": [
    "## Part B: Exploratory Data Analysis (EDA)"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "# Plot 1: Loan Status vs Credit History\n",
    "plt.figure(figsize=(8, 5))\n",
    "sns.countplot(x='Credit_History', hue='Loan_Status', data=df)\n",
    "plt.title('Loan Status vs Credit History')\n",
    "plt.show()"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "# Plot 2: Income Distribution\n",
    "plt.figure(figsize=(10, 5))\n",
    "sns.histplot(df['ApplicantIncome'], kde=True)\n",
    "plt.title('Applicant Income Distribution')\n",
    "plt.show()"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "# Plot 3: Loan Amount vs Approval Status\n",
    "plt.figure(figsize=(8, 5))\n",
    "sns.boxplot(x='Loan_Status', y='LoanAmount', data=df)\n",
    "plt.title('Loan Amount vs Loan Status')\n",
    "plt.show()"
   ]
  },
  {
   "cell_type": "markdown",
   "metadata": {},
   "source": [
    "### Insights from EDA:\n",
    "1. **Credit History**: Applicants with a credit history of 1.0 are significantly more likely to get their loan approved compared to those with 0.0.\n",
    "2. **Income Distribution**: The applicant income is right-skewed, indicating typical income disparity with a few high earners.\n",
    "3. **Loan Amount**: The median loan amount for approved and rejected loans seems comparable, but there are more outliers in the approved category."
   ]
  },
  {
   "cell_type": "markdown",
   "metadata": {},
   "source": [
    "## Part C: Model Building"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "from sklearn.model_selection import train_test_split\n",
    "\n",
    "X = df.drop('Loan_Status', axis=1)\n",
    "y = df['Loan_Status']\n",
    "\n",
    "X_train, X_test, y_train, y_test = train_test_split(X, y, test_size=0.2, random_state=42)\n",
    "\n",
    "print(\"Training shape:\", X_train.shape)\n",
    "print(\"Testing shape:\", X_test.shape)"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "from sklearn.ensemble import RandomForestClassifier\n",
    "\n",
    "# Train Random Forest\n",
    "rf_model = RandomForestClassifier(n_estimators=100, random_state=42)\n",
    "rf_model.fit(X_train, y_train)\n",
    "rf_pred = rf_model.predict(X_test)\n",
    "print(\"Random Forest trained.\")"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "from xgboost import XGBClassifier\n",
    "\n",
    "# Train XGBoost\n",
    "xgb_model = XGBClassifier(use_label_encoder=False, eval_metric='logloss', random_state=42)\n",
    "xgb_model.fit(X_train, y_train)\n",
    "xgb_pred = xgb_model.predict(X_test)\n",
    "print(\"XGBoost trained.\")"
   ]
  },
  {
   "cell_type": "markdown",
   "metadata": {},
   "source": [
    "## Part D: Model Evaluation"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "from sklearn.metrics import accuracy_score, confusion_matrix, classification_report\n",
    "\n",
    "def evaluate_model(name, y_true, y_pred):\n",
    "    acc = accuracy_score(y_true, y_pred)\n",
    "    cm = confusion_matrix(y_true, y_pred)\n",
    "    report = classification_report(y_true, y_pred)\n",
    "    \n",
    "    print(f\"--- {name} Results ---\")\n",
    "    print(f\"Accuracy: {acc:.4f}\")\n",
    "    print(\"Confusion Matrix:\")\n",
    "    print(cm)\n",
    "    print(\"Classification Report:\")\n",
    "    print(report)\n",
    "    return acc\n",
    "\n",
    "rf_acc = evaluate_model(\"Random Forest\", y_test, rf_pred)\n",
    "xgb_acc = evaluate_model(\"XGBoost\", y_test, xgb_pred)"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "# Identify better model\n",
    "if rf_acc > xgb_acc:\n",
    "    print(f\"Random Forest performs better with accuracy {rf_acc:.4f}\")\n",
    "elif xgb_acc > rf_acc:\n",
    "    print(f\"XGBoost performs better with accuracy {xgb_acc:.4f}\")\n",
    "else:\n",
    "    print(f\"Both models perform equally well with accuracy {rf_acc:.4f}\")"
   ]
  },
  {
   "cell_type": "markdown",
   "metadata": {},
   "source": [
    "## Part E: Prediction"
   ]
  },
  {
   "cell_type": "code",
   "execution_count": None,
   "metadata": {},
   "outputs": [],
   "source": [
    "# New applicant details\n",
    "new_applicant_data = {\n",
    "    'Gender': 'Male',\n",
    "    'Married': 'Yes',\n",
    "    'Education': 'Graduate',\n",
    "    'ApplicantIncome': 5000,\n",
    "    'CoapplicantIncome': 2000,\n",
    "    'LoanAmount': 150,\n",
    "    'Credit_History': 1.0,\n",
    "    'Property_Area': 'Urban'\n",
    "}\n",
    "\n",
    "# Function to preprocess and predict\n",
    "def predict_loan_status(data, model):\n",
    "    # Convert to DataFrame\n",
    "    input_df = pd.DataFrame([data])\n",
    "    \n",
    "    # Preprocessing (must match training steps)\n",
    "    # Encoding mappings manual for this example (consistency with training)\n",
    "    gender_map = {'Male': 1, 'Female': 0}\n",
    "    married_map = {'Yes': 1, 'No': 0}\n",
    "    education_map = {'Graduate': 0, 'Not Graduate': 1} \n",
    "    prop_map = {'Rural': 0, 'Semiurban': 1, 'Urban': 2} \n",
    "    \n",
    "    # Check if key exists in input data maps, else handle error or default\n",
    "    input_df['Gender'] = input_df['Gender'].map(gender_map)\n",
    "    input_df['Married'] = input_df['Married'].map(married_map)\n",
    "    input_df['Education'] = input_df['Education'].map(education_map)\n",
    "    input_df['Property_Area'] = input_df['Property_Area'].map(prop_map)\n",
    "    \n",
    "    # Scaling\n",
    "    input_df[num_cols] = scaler.transform(input_df[num_cols])\n",
    "    \n",
    "    # Predict\n",
    "    prediction = model.predict(input_df)\n",
    "    \n",
    "    # Decode prediction\n",
    "    # Based on LabelEncoder sorts: ['Approved', 'Rejected'] -> 0=Approved, 1=Rejected\n",
    "    classes = ['Approved', 'Rejected']\n",
    "    result = classes[prediction[0]]\n",
    "    \n",
    "    return result\n",
    "\n",
    "# Use the Random Forest model for prediction\n",
    "final_prediction = predict_loan_status(new_applicant_data, rf_model)\n",
    "print(f\"Prediction for new applicant: Loan {final_prediction}\")"
   ]
  }
 ],
 "metadata": {
  "kernelspec": {
   "display_name": "Python 3",
   "language": "python",
   "name": "python3"
  },
  "language_info": {
   "codemirror_mode": {
    "name": "ipython",
    "version": 3
   },
   "file_extension": ".py",
   "mimetype": "text/x-python",
   "name": "python",
   "nbconvert_exporter": "python",
   "pygments_lexer": "ipython3",
   "version": "3.8.8"
  }
 },
 "nbformat": 4,
 "nbformat_minor": 5
}

with open('Loan_Approval_Prediction.ipynb', 'w') as f:
    json.dump(notebook, f, indent=1)

print("Jupyter Notebook 'Loan_Approval_Prediction.ipynb' generated successfully.")
