#version 450

/* Each pixel is the element of its column, as the table it is asked for stores it. */

layout(std140, set = 0, binding = 0) uniform Values {
    vec4 area;
    ivec4 reads;
} values;

layout(set = 0, binding = 1) uniform usampler2D bytes_read;
layout(set = 0, binding = 2) uniform usampler2D fours_read;
layout(set = 0, binding = 3) uniform isampler2D shorts_read;

layout(location = 0) out vec4 out_color;

void main() {
    ivec2 element = ivec2(int(gl_FragCoord.x) & 3, 0);

    if (values.reads.x == 1) {
        out_color = vec4(uvec4(texelFetch(fours_read, element, 0).rgb, 255u)) / 255.0;
    } else if (values.reads.x == 2) {
        int number = texelFetch(shorts_read, element, 0).r;

        /* Below zero is red, and above it green. */
        out_color = vec4(float(max(-number, 0)), float(max(number, 0)), 0.0, 255.0) / 255.0;
    } else if (values.reads.x == 3) {
        out_color = vec4(1.0);
    } else {
        out_color = vec4(vec3(float(texelFetch(bytes_read, element, 0).r) / 255.0), 1.0);
    }
}
