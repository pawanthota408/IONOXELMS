import pandas as pd
import numpy as np
import random

def generate_loan_data(num_rows=600):
    np.random.seed(42)
    random.seed(42)

    data = {
        'Gender': np.random.choice(['Male', 'Female'], num_rows, p=[0.8, 0.2]),
        'Married': np.random.choice(['Yes', 'No'], num_rows, p=[0.65, 0.35]),
        'Education': np.random.choice(['Graduate', 'Not Graduate'], num_rows, p=[0.78, 0.22]),
        'ApplicantIncome': np.random.randint(1500, 81000, num_rows),
        'CoapplicantIncome': np.random.randint(0, 40000, num_rows),
        'LoanAmount': np.random.randint(9, 700, num_rows),
        'Credit_History': np.random.choice([0.0, 1.0], num_rows, p=[0.16, 0.84]),
        'Property_Area': np.random.choice(['Urban', 'Semiurban', 'Rural'], num_rows),
        'Loan_Status': np.random.choice(['Y', 'N'], num_rows, p=[0.69, 0.31]) # Using 'Y' and 'N' as is common in this dataset type, map later if needed
    }

    df = pd.DataFrame(data)

    # Introduce some missing values
    for col in ['Gender', 'Married', 'LoanAmount', 'Credit_History']:
        df.loc[df.sample(frac=0.02).index, col] = np.nan

    # Map Loan_Status to Approved/Rejected if preferred by user description, 
    # but standards usually use Y/N. The prompt asks for Approved/Rejected prediction.
    # Let's keep typical dataset format (Y/N) and we'll decode it in the notebook or leave it as class labels.
    # Actually, prompt says "Loan Status: Target variable (Approved / Rejected)". Let's stick to that string or map Y->Approved.
    df['Loan_Status'] = df['Loan_Status'].map({'Y': 'Approved', 'N': 'Rejected'})

    return df

if __name__ == "__main__":
    df = generate_loan_data()
    df.to_csv('loan_data.csv', index=False)
    print("loan_data.csv created successfully.")
