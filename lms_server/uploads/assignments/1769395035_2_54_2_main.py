import data_generator
import part_a_unsupervised
import part_b_supervised
import part_c_reinforcement
import sys
import os

def main():
    print("==========================================")
    print("   STUDENT DATASET ANALYSIS PIPELINE      ")
    print("==========================================")
    
    # Step 1: Generate Data
    print("\n[STEP 1] Generating Dataset...")
    data_generator.generate_student_data()
    
    if not os.path.exists('student_data.csv'):
        print("CRITICAL ERROR: 'student_data.csv' was not created.")
        return

    # Step 2: Unsupervised Learning
    print("\n[STEP 2] Running Unsupervised Learning (Clustering)...")
    part_a_unsupervised.run_unsupervised_learning()
    
    if not os.path.exists('student_data_with_clusters.csv'):
        print("CRITICAL ERROR: 'student_data_with_clusters.csv' was not created.")
        return

    # Step 3: Supervised Learning
    print("\n[STEP 3] Running Supervised Learning (Prediction)...")
    part_b_supervised.run_supervised_learning()

    # Step 4: Reinforcement Learning
    print("\n[STEP 4] Running Reinforcement Learning (Recommendation)...")
    part_c_reinforcement.run_reinforcement_learning()
    
    print("\n==========================================")
    print("   PIPELINE COMPLETED SUCCESSFULLY        ")
    print("==========================================")

if __name__ == "__main__":
    main()
