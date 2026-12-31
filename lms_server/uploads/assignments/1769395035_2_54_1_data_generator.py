import pandas as pd
import numpy as np
import random

def generate_student_data(num_students=500):
    """Generates a synthetic student dataset."""
    np.random.seed(42)  # For reproducibility
    
    data = {
        'student_id': range(1, num_students + 1),
        'study_hours': np.random.uniform(1, 10, num_students).round(1),
        'quiz_attempts': np.random.randint(1, 6, num_students),
        'attendance': np.random.randint(50, 100, num_students),
        'assignments_done': np.random.randint(0, 20, num_students),
        'practice_frequency': np.random.choice(['Daily', 'Weekly', 'Rarely'], num_students),
        'past_score': np.random.uniform(40, 100, num_students).round(1)
    }
    
    df = pd.DataFrame(data)
    
    # Map practice_frequency to numeric for correlation logic (optional but helpful for realistic data)
    practice_map = {'Daily': 3, 'Weekly': 2, 'Rarely': 1}
    practice_score = df['practice_frequency'].map(practice_map)

    # Generate final_score with some noise but correlated to inputs
    # Formula: Base + Study*3 + Attendance*0.2 + Assignments*1 + Past*0.4 + Practice*2 + Noise
    df['final_score'] = (
        10 + 
        df['study_hours'] * 3 + 
        df['attendance'] * 0.2 + 
        df['assignments_done'] * 1 + 
        df['past_score'] * 0.4 +
        practice_score * 2 + 
        np.random.normal(0, 5, num_students)
    ).clip(0, 100).round(1)

    print(f"Generated {num_students} student records.")
    df.to_csv('student_data.csv', index=False)
    return df

if __name__ == "__main__":
    generate_student_data()
