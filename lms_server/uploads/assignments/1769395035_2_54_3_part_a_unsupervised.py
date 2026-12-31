import pandas as pd
import numpy as np
import matplotlib.pyplot as plt
import seaborn as sns
from sklearn.preprocessing import StandardScaler
from sklearn.cluster import KMeans

def run_unsupervised_learning():
    print("\n--- Part A: Unsupervised Learning ---")
    
    # 1. Load Data
    try:
        df = pd.read_csv('student_data.csv')
        print("First 10 rows of the dataset:")
        print(df.head(10))
    except FileNotFoundError:
        print("Error: student_data.csv not found. Please run data_generator.py first.")
        return

    # Prepare features for clustering
    # Need to encode categorical 'practice_frequency' first if we want to use it, 
    # but k-means needs numerical. Let's map it or drop it. 
    # The prompt lists it as a feature. Let's map it.
    practice_map = {'Daily': 3, 'Weekly': 2, 'Rarely': 1}
    df['practice_numeric'] = df['practice_frequency'].map(practice_map)
    
    # Features selected for clustering
    features = ['study_hours', 'quiz_attempts', 'attendance', 'assignments_done', 'practice_numeric', 'past_score']
    X = df[features]

    # 2. Feature Scaling
    # Why needed? K-Means is distance-based. Features with larger scales (e.g., attendance 50-100) 
    # would dominate features with smaller scales (e.g., study_hours 1-10) without scaling.
    print("\nPerforming Feature Scaling...")
    scaler = StandardScaler()
    X_scaled = scaler.fit_transform(X)

    # 3. Apply K-Means Clustering (k=4)
    print("Applying K-Means Clustering with k=4...")
    kmeans = KMeans(n_clusters=4, random_state=42, n_init=10)
    clusters = kmeans.fit_predict(X_scaled)
    df['cluster'] = clusters

    # 4. Visualize Clusters
    print("Visualizing clusters (Study Hours vs Past Score)...")
    plt.figure(figsize=(10, 6))
    sns.scatterplot(data=df, x='study_hours', y='past_score', hue='cluster', palette='viridis', style='cluster')
    plt.title('Student Clusters: Study Hours vs Past Score')
    plt.xlabel('Study Hours')
    plt.ylabel('Past Score')
    plt.legend(title='Cluster')
    plt.savefig('clusters.png')
    print("Cluster visualization saved as 'clusters.png'.")

    # 5. Interpret Clusters
    print("\nCluster Interpretation (Mean values per cluster):")
    # numeric_only=True is required for future pandas versions if 'practice_frequency' is still string
    interpretation = df.groupby('cluster')[features + ['final_score']].mean()
    print(interpretation)
    
    # Assign labels based on the means (This is a heuristic interpretation)
    # We can programmatically define them provided we know which cluster is which. 
    # Since K-Means is random-seeded 42, we can assume some stability or just print the table for user to see.
    # For now, let's just output the stored cluster column to a file for Part B
    df.to_csv('student_data_with_clusters.csv', index=False)
    print("Saved dataset with clusters to 'student_data_with_clusters.csv'.")

if __name__ == "__main__":
    run_unsupervised_learning()
